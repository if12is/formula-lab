import { spawnSync } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterAll, describe, expect, it } from 'vitest';
import { buildManifests } from '../scripts/update-manifest.mjs';
import { parseManifest } from '../src/update/manifest';
import { secureRedirectFetch, type RawFetch, type RawResponse } from '../src/update/redirect-fetch';
import { ReleaseInstaller, type InstallerEffects } from '../src/update/release-installer';
import { UpdateService, type UpdateFetch } from '../src/update/service';

const tmp = mkdtempSync(join(tmpdir(), 'fl-release-'));
afterAll(() => rmSync(tmp, { recursive: true, force: true }));

const HASH = 'a'.repeat(128);
const files = [
  { name: 'FormulaLab-1.2.3-win-x64.exe', sha512: HASH, size: 10 },
  { name: 'FormulaLab-1.2.3-win-x64.exe.blockmap', sha512: HASH, size: 11 },
  { name: 'FormulaLab-1.2.3-linux-x86_64.AppImage', sha512: HASH, size: 20 },
  { name: 'FormulaLab-1.2.3-mac-arm64.dmg', sha512: HASH, size: 30 },
  { name: 'FormulaLab-1.2.3-mac-arm64.zip', sha512: HASH, size: 31 },
  { name: 'FormulaLab-1.2.3-mac-x64.dmg', sha512: HASH, size: 32 },
];
const baseInput = { version: '1.2.3', channel: 'stable' as const, baseUrl: 'https://github.com/if12is/formula-lab/releases/download/app-v1.2.3/', releasedAt: '2026-12-10T00:00:00Z', minSupportedVersion: '0.0.0', files };

describe('release manifests (CI output the app consumes)', () => {
  it('writes one manifest per target, each accepted by the app parser, with the installer only', () => {
    const out = buildManifests(baseInput);
    expect(Object.keys(out).sort()).toEqual([
      'stable-darwin-arm64.json', 'stable-darwin-x64.json', 'stable-linux-x64.json', 'stable-win32-x64.json',
    ]);
    const win = parseManifest(out['stable-win32-x64.json']);
    expect(win.files).toEqual([{ url: 'https://github.com/if12is/formula-lab/releases/download/app-v1.2.3/FormulaLab-1.2.3-win-x64.exe', sha512: HASH, size: 10 }]);
    expect(parseManifest(out['stable-linux-x64.json']).files[0]?.size).toBe(20);
    expect(parseManifest(out['stable-darwin-arm64.json']).files[0]?.size).toBe(30);
    expect(win.mirrorSchemaVersion).toBeNull();
  });

  it('keeps the schema version when given, skips targets with no installer, and refuses ambiguity or a bad hash', () => {
    const only = buildManifests({ ...baseInput, mirrorSchemaVersion: 2, files: [files[0]!] });
    expect(Object.keys(only)).toEqual(['stable-win32-x64.json']);
    expect(parseManifest(only['stable-win32-x64.json']).mirrorSchemaVersion).toBe(2);
    expect(() => buildManifests({ ...baseInput, files: [files[0]!, { ...files[0]!, name: 'FormulaLab-1.2.3-win-x64-copy.exe' }] })).toThrow('more than one installer');
    expect(() => buildManifests({ ...baseInput, files: [{ ...files[0]!, sha512: 'xyz' }] })).toThrow('bad hash');
    expect(() => buildManifests({ ...baseInput, files: [files[1]!] })).toThrow('no installer');
  });
});

const response = (status: number, location?: string): RawResponse => ({
  ok: status >= 200 && status < 300, status, json: async () => ({}), arrayBuffer: async () => new ArrayBuffer(0),
  headers: { get: (name: string) => (name.toLowerCase() === 'location' ? (location ?? null) : null) },
});

describe('secureRedirectFetch (GitHub answers every asset with a redirect)', () => {
  it('follows https redirects, including a relative one, and returns the final response', async () => {
    const seen: string[] = [];
    const raw: RawFetch = async (url) => {
      seen.push(url);
      return seen.length === 1 ? response(302, 'https://objects.example.test/a') : seen.length === 2 ? response(301, '/b') : response(200);
    };
    const final = await secureRedirectFetch(raw)('https://github.com/x', { redirect: 'secure-only' });
    expect(final.status).toBe(200);
    expect(seen).toEqual(['https://github.com/x', 'https://objects.example.test/a', 'https://objects.example.test/b']);
  });

  it('refuses a redirect to plain http (before requesting it), a missing location and a loop', async () => {
    const down = secureRedirectFetch(async () => response(302, 'http://evil.example.test/x'));
    await expect(down('https://github.com/x', { redirect: 'secure-only' })).rejects.toMatchObject({ code: 'insecure_url' });
    const none = secureRedirectFetch(async () => response(302));
    await expect(none('https://github.com/x', { redirect: 'secure-only' })).rejects.toMatchObject({ code: 'redirect_invalid' });
    let calls = 0;
    const loop = secureRedirectFetch(async () => { calls += 1; return response(302, 'https://github.com/x'); });
    await expect(loop('https://github.com/x', { redirect: 'secure-only' })).rejects.toMatchObject({ code: 'too_many_redirects' });
    expect(calls).toBe(6);
  });
});

describe('update feed per target', () => {
  it('asks for <channel>-<platform>-<arch>.json when a target is set, and <channel>.json otherwise', async () => {
    const urls: string[] = [];
    const fetcher: UpdateFetch = async (url) => {
      urls.push(url);
      return { ok: true, status: 200, json: async () => ({ version: '0.1.0', channel: 'stable', releasedAt: '2026-12-01T00:00:00Z', minSupportedVersion: '0.0.0', files: [{ url: 'https://x.test/a', sha512: HASH, size: 1 }] }), arrayBuffer: async () => new ArrayBuffer(1) };
    };
    const make = (target: string | null) => new UpdateService({
      config: () => ({ enabled: true, channel: 'stable', feedUrl: 'https://github.com/if12is/formula-lab/releases/latest/download', intervalSeconds: null }),
      currentVersion: '0.1.0', networkAllowed: () => true, fetch: fetcher, now: () => '2026-12-10T00:00:00Z', target,
      installer: { available: false, stage: async () => '', scheduleInstall: async () => {} },
      database: { pendingOutbox: () => 0, schemaVersion: () => 1, appSchemaVersion: 1, backup: () => '' },
      store: { load: () => ({ lastCheckAt: null }), save: () => {} },
    });
    await make('win32-x64').check();
    await make(null).check();
    expect(urls).toEqual([
      'https://github.com/if12is/formula-lab/releases/latest/download/stable-win32-x64.json',
      'https://github.com/if12is/formula-lab/releases/latest/download/stable.json',
    ]);
  });
});

describe('ReleaseInstaller', () => {
  function rig(platform: NodeJS.Platform, over: { packaged?: boolean; appImage?: string | null } = {}) {
    const effects = { spawned: [] as string[][], replaced: [] as string[][] };
    const fx: InstallerEffects = {
      spawnDetached: (c, a) => { effects.spawned.push([c, ...a]); },
      replaceExecutable: (s, t) => { effects.replaced.push([s, t]); },
    };
    const dir = mkdtempSync(join(tmp, 'u-'));
    const installer = new ReleaseInstaller(dir, { platform, packaged: over.packaged ?? true, appImagePath: over.appImage ?? null }, fx);
    return { installer, effects, dir };
  }
  const bytes = (name: string) => ({ name, bytes: new Uint8Array([1, 2, 3]) });

  it('is available only for a packaged Windows build or a packaged AppImage; never for macOS or a development run', () => {
    expect(rig('win32').installer.available).toBe(true);
    expect(rig('linux', { appImage: '/opt/FL.AppImage' }).installer.available).toBe(true);
    expect(rig('linux').installer.available).toBe(false);
    expect(rig('darwin').installer.available).toBe(false);
    expect(rig('win32', { packaged: false }).installer.available).toBe(false);
  });

  it('Windows: stages the verified file, applies nothing until quit, then runs the setup silently once', async () => {
    const { installer, effects, dir } = rig('win32');
    const at = await installer.stage('1.2.3', [bytes('FormulaLab-1.2.3-win-x64.exe')]);
    expect(at).toBe(join(dir, '1.2.3'));
    expect(readdirSync(at)).toEqual(['FormulaLab-1.2.3-win-x64.exe']);
    await installer.scheduleInstall('1.2.3', at);
    expect(effects.spawned).toEqual([]);
    expect(installer.hasPending()).toBe(true);
    installer.applyPendingOnQuit();
    installer.applyPendingOnQuit();
    expect(effects.spawned).toEqual([[join(at, 'FormulaLab-1.2.3-win-x64.exe'), '--updated', '/S', '--force-run']]);
  });

  it('Linux: replaces the running AppImage on quit', async () => {
    const { installer, effects } = rig('linux', { appImage: '/home/u/FL.AppImage' });
    const at = await installer.stage('1.2.3', [bytes('FormulaLab-1.2.3-linux-x86_64.AppImage')]);
    await installer.scheduleInstall('1.2.3', at);
    installer.applyPendingOnQuit();
    expect(effects.replaced).toEqual([[join(at, 'FormulaLab-1.2.3-linux-x86_64.AppImage'), '/home/u/FL.AppImage']]);
  });

  it('refuses to schedule when unavailable or when the staged folder has no (or two) installers; nothing runs', async () => {
    const mac = rig('darwin');
    await expect(mac.installer.scheduleInstall('1.2.3', mac.dir)).rejects.toMatchObject({ code: 'installer_not_available' });
    const win = rig('win32');
    const at = await win.installer.stage('1.2.3', [bytes('a.exe'), bytes('b.exe')]);
    await expect(win.installer.scheduleInstall('1.2.3', at)).rejects.toMatchObject({ code: 'installer_file_missing' });
    const empty = rig('win32');
    const at2 = await empty.installer.stage('1.2.3', [bytes('notes.txt')]);
    await expect(empty.installer.scheduleInstall('1.2.3', at2)).rejects.toMatchObject({ code: 'installer_file_missing' });
    win.installer.applyPendingOnQuit();
    expect(win.effects.spawned).toEqual([]);
  });
});

describe('apply-version.mjs (git tag -> desktop version)', () => {
  function run(tag: string): { status: number | null; version: string } {
    const dir = mkdtempSync(join(tmp, 'v-'));
    mkdirSync(join(dir, 'scripts'));
    copyFileSync(join(__dirname, '../scripts/apply-version.mjs'), join(dir, 'scripts/apply-version.mjs'));
    writeFileSync(join(dir, 'package.json'), '{"name":"x","version":"0.1.0"}\n');
    const result = spawnSync(process.execPath, [join(dir, 'scripts/apply-version.mjs'), tag], { encoding: 'utf8' });
    return { status: result.status, version: JSON.parse(readFileSync(join(dir, 'package.json'), 'utf8')).version };
  }

  it('takes app-v1.4.2 and v1.4.2 as 1.4.2, keeps a prerelease, and rejects anything else without touching the file', () => {
    expect(run('app-v1.4.2')).toEqual({ status: 0, version: '1.4.2' });
    expect(run('v2.0.0-beta.1')).toEqual({ status: 0, version: '2.0.0-beta.1' });
    expect(run('app-v1.4')).toEqual({ status: 2, version: '0.1.0' });
    expect(run('release-1')).toEqual({ status: 2, version: '0.1.0' });
  });
});
