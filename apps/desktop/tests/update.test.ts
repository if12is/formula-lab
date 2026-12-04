import { DatabaseSync } from 'node:sqlite';
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterAll, describe, expect, it } from 'vitest';
import { openDatabase } from '../src/db/database';
import { MIRROR_SCHEMA } from '../src/db/mirror';
import { parseUpdateConfig, type UpdateConfig } from '../src/update/config';
import { parseManifest, sha512Hex, UpdateError, verifyFile } from '../src/update/manifest';
import { assessOutbox, backupDatabase, checkSchemaCompat, needsBackup, outboxGate } from '../src/update/safety';
import { UpdateService, type StagedFile, type UpdateDatabase, type UpdateFetch, type UpdateInstaller } from '../src/update/service';
import { compareSemver, parseSemver } from '../src/update/version';

const tmp = mkdtempSync(join(tmpdir(), 'fl-update-'));
afterAll(() => rmSync(tmp, { recursive: true, force: true }));

describe('semver comparison (hand-computed)', () => {
  it('compares numerically, not as text: 1.2.3 < 1.10.0 and 2.0.0 > 1.99.99', () => {
    expect(compareSemver('1.2.3', '1.10.0')).toBe(-1);
    expect(compareSemver('2.0.0', '1.99.99')).toBe(1);
    expect(compareSemver('0.1.0', '0.1.0')).toBe(0);
  });

  it('follows the semver 2.0.0 prerelease precedence chain from the spec, and ignores build metadata', () => {
    const chain = ['1.0.0-alpha', '1.0.0-alpha.1', '1.0.0-alpha.beta', '1.0.0-beta', '1.0.0-beta.2', '1.0.0-beta.11', '1.0.0-rc.1', '1.0.0'];
    for (let i = 0; i < chain.length - 1; i += 1) {
      expect(compareSemver(chain[i] as string, chain[i + 1] as string)).toBe(-1);
      expect(compareSemver(chain[i + 1] as string, chain[i] as string)).toBe(1);
    }
    expect(compareSemver('1.0.0+build.1', '1.0.0+build.2')).toBe(0);
  });

  it('rejects text that is not a semantic version', () => {
    for (const bad of ['1.0', '01.0.0', 'v1.0.0', '1.0.0-', '1.0.0-01', '']) {
      expect(parseSemver(bad)).toBeNull();
    }
    expect(() => compareSemver('1.0', '1.0.0')).toThrow('invalid_version');
  });
});

const bytes = new TextEncoder().encode('formula-lab-installer-fixture');
const goodHash = sha512Hex(bytes);
const manifestOf = (over: Record<string, unknown> = {}): Record<string, unknown> => ({
  version: '0.2.0', channel: 'stable', releasedAt: '2026-12-01T00:00:00Z', minSupportedVersion: '0.1.0',
  files: [{ url: 'https://updates.example.test/app-0.2.0.bin', sha512: goodHash, size: bytes.byteLength }],
  ...over,
});

describe('manifest and file verification', () => {
  it('sha512 of "abc" matches the published test vector', () => {
    expect(sha512Hex(new TextEncoder().encode('abc'))).toBe('ddaf35a193617abacc417349ae20413112e6fa4e89a97ea20a9eeee64b55d39a2192992a274fc1a836ba3c23a3feebbd454d4423643ce80e2a9ac94fa54ca49f');
  });

  it('accepts the right bytes and refuses a wrong hash or a wrong size, before anything is staged', () => {
    const file = parseManifest(manifestOf()).files[0]!;
    expect(() => verifyFile(file, bytes)).not.toThrow();
    const tampered = new Uint8Array(bytes);
    tampered[0] = (tampered[0] as number) ^ 1;
    expect(() => verifyFile(file, tampered)).toThrow(expect.objectContaining({ code: 'hash_mismatch' }));
    expect(() => verifyFile(file, bytes.slice(1))).toThrow(expect.objectContaining({ code: 'size_mismatch' }));
  });

  it('refuses malformed manifests, non-https file urls and bad hashes', () => {
    expect(() => parseManifest(manifestOf({ version: 'x' }))).toThrow('manifest_invalid');
    expect(() => parseManifest(manifestOf({ channel: 'nightly' }))).toThrow('manifest_invalid');
    expect(() => parseManifest(manifestOf({ files: [] }))).toThrow('manifest_invalid');
    expect(() => parseManifest(manifestOf({ files: [{ url: 'http://evil.example.test/a.bin', sha512: goodHash, size: 5 }] }))).toThrow('files[0].url');
    expect(() => parseManifest(manifestOf({ files: [{ url: 'https://a.test/a.bin', sha512: 'abc', size: 5 }] }))).toThrow('files[0].sha512');
    expect(parseManifest(manifestOf({ files: [{ url: 'http://localhost:9/a.bin', sha512: goodHash, size: 5 }] })).files).toHaveLength(1);
  });
});

describe('schema guard, outbox warning and backup', () => {
  it('a database from a newer app is refused, an older one needs migration, equal is fine', () => {
    expect(checkSchemaCompat(2, 1)).toBe('database_newer');
    expect(checkSchemaCompat(1, 2)).toBe('database_older');
    expect(checkSchemaCompat(1, 1)).toBe('ok');
  });

  it('openDatabase refuses to open a database whose schema is newer than the app supports', () => {
    const path = join(tmp, 'newer.sqlite');
    openDatabase(path).close();
    const raw = new DatabaseSync(path);
    raw.prepare("UPDATE sync_meta SET value = ? WHERE key = 'schema_version'").run(String(MIRROR_SCHEMA.schemaVersion + 1));
    raw.close();
    expect(() => openDatabase(path)).toThrow('schema_newer_than_supported');
  });

  it('backup is needed unless the release declares the same mirror schema', () => {
    expect(needsBackup(null, 1)).toBe(true);
    expect(needsBackup(2, 1)).toBe(true);
    expect(needsBackup(1, 1)).toBe(false);
  });

  it('warns on a non-empty outbox and blocks install until acknowledged', () => {
    expect(assessOutbox(0)).toEqual({ pending: 0, warn: false });
    expect(assessOutbox(3)).toEqual({ pending: 3, warn: true });
    expect(() => outboxGate(0, false)).not.toThrow();
    expect(() => outboxGate(3, false)).toThrow(expect.objectContaining({ code: 'outbox_not_empty' }));
    expect(() => outboxGate(3, true)).not.toThrow();
  });

  it('the backup is a real copy that keeps the unsynced outbox entries, and never overwrites a previous backup', () => {
    const path = join(tmp, 'live.sqlite');
    const db = openDatabase(path);
    db.exec("INSERT INTO sync_meta (key, value) VALUES ('marker', 'kept')");
    const first = backupDatabase(db, path, '0.1.0', '0.2.0');
    const second = backupDatabase(db, path, '0.1.0', '0.2.0');
    expect(first).toBe(`${path}.pre-update-0.1.0-to-0.2.0.bak`);
    expect(second).toBe(`${path}.pre-update-0.1.0-to-0.2.0-2.bak`);
    expect(existsSync(first)).toBe(true);
    expect(readFileSync(first).byteLength).toBeGreaterThan(0);
    const copy = new DatabaseSync(first, { readOnly: true });
    expect((copy.prepare("SELECT value FROM sync_meta WHERE key = 'marker'").get() as { value: string }).value).toBe('kept');
    expect(Number((copy.prepare("SELECT COUNT(*) AS n FROM outbox").get() as { n: number }).n)).toBe(0);
    copy.close();
    db.close();
  });
});

describe('UpdateService flow', () => {
  const on: UpdateConfig = { enabled: true, channel: 'stable', feedUrl: 'https://updates.example.test/feed', intervalSeconds: null };

  function rig(opts: { config?: Partial<UpdateConfig>; manifest?: Record<string, unknown>; fileBytes?: Uint8Array; network?: boolean; pending?: number; dbSchema?: number; installerAvailable?: boolean } = {}) {
    const calls: string[] = [];
    const staged: StagedFile[][] = [];
    const log: string[] = [];
    let network = opts.network ?? true;
    const fetcher: UpdateFetch = async (url) => {
      calls.push(url);
      return {
        ok: true, status: 200,
        json: async () => opts.manifest ?? manifestOf(),
        arrayBuffer: async () => (opts.fileBytes ?? bytes).slice().buffer as ArrayBuffer,
      };
    };
    const installer: UpdateInstaller = {
      available: opts.installerAvailable ?? true,
      stage: async (_v, files) => { staged.push(files); return '/staged'; },
      scheduleInstall: async () => { log.push('scheduled'); },
    };
    const database: UpdateDatabase = {
      pendingOutbox: () => opts.pending ?? 0,
      schemaVersion: () => opts.dbSchema ?? 1,
      appSchemaVersion: 1,
      backup: (from, to) => { log.push('backup'); return `/b/${from}-${to}.bak`; },
    };
    const service = new UpdateService({
      config: () => ({ ...on, ...opts.config }), currentVersion: '0.1.0', networkAllowed: () => network, fetch: fetcher,
      now: () => '2026-12-04T10:00:00Z', installer, database, store: { load: () => ({ lastCheckAt: null }), save: () => {} },
    });
    return { service, calls, staged, log, setNetwork: (v: boolean) => { network = v; } };
  }

  it('is off by default and never fetches while disabled, without a feed, or without network permission', async () => {
    const { service, calls, setNetwork } = rig({ config: parseUpdateConfig({}) });
    await expect(service.check()).rejects.toMatchObject({ code: 'update_disabled' });
    const noFeed = rig({ config: { feedUrl: null } });
    await expect(noFeed.service.check()).rejects.toMatchObject({ code: 'no_feed_url' });
    const denied = rig({ network: false });
    await expect(denied.service.check()).rejects.toMatchObject({ code: 'network_not_allowed' });
    expect(calls.length + noFeed.calls.length + denied.calls.length).toBe(0);
    setNetwork(true);
  });

  it('refuses a non-https feed except localhost', async () => {
    const bad = rig({ config: { feedUrl: 'http://updates.example.test/feed' } });
    await expect(bad.service.check()).rejects.toMatchObject({ code: 'insecure_feed_url' });
    expect(bad.calls).toEqual([]);
    const local = rig({ config: { feedUrl: 'http://localhost:8123/feed' } });
    await expect(local.service.check()).resolves.toMatchObject({ phase: 'available' });
    expect(local.calls).toEqual(['http://localhost:8123/feed/stable.json']);
  });

  it('check -> stage -> install on restart: backup first, outbox acknowledged, installer receives the verified bytes', async () => {
    const r = rig({ pending: 2 });
    const checked = await r.service.check();
    expect(checked).toMatchObject({ phase: 'available', lastCheckAt: '2026-12-04T10:00:00Z', available: { version: '0.2.0', belowMinSupported: false, mirrorSchemaChange: true } });
    expect((await r.service.stage()).phase).toBe('staged');
    expect(r.staged[0]?.[0]?.name).toBe('app-0.2.0.bin');
    await expect(r.service.installOnRestart({ acknowledgeOutbox: false })).rejects.toMatchObject({ code: 'outbox_not_empty' });
    expect(r.log).toEqual([]);
    const done = await r.service.installOnRestart({ acknowledgeOutbox: true });
    expect(r.log).toEqual(['backup', 'scheduled']);
    expect(done).toMatchObject({ phase: 'install_scheduled', backupPath: '/b/0.1.0-0.2.0.bak' });
  });

  it('a wrong hash stops the staging: the installer never receives any file', async () => {
    const r = rig({ fileBytes: new TextEncoder().encode('tampered-bytes-of-other-size') });
    await r.service.check();
    await expect(r.service.stage()).rejects.toBeInstanceOf(UpdateError);
    expect(r.staged).toEqual([]);
    expect(r.service.status()).toMatchObject({ phase: 'available', lastError: 'size_mismatch' });
    const sameSize = rig({ fileBytes: new Uint8Array(bytes.byteLength) });
    await sameSize.service.check();
    await expect(sameSize.service.stage()).rejects.toMatchObject({ code: 'hash_mismatch' });
    expect(sameSize.staged).toEqual([]);
  });

  it('never downgrades, treats the same version as up to date, and refuses another channel', async () => {
    const down = rig({ manifest: manifestOf({ version: '0.0.9' }) });
    await expect(down.service.check()).rejects.toMatchObject({ code: 'downgrade_refused' });
    const same = rig({ manifest: manifestOf({ version: '0.1.0' }) });
    expect(await same.service.check()).toMatchObject({ phase: 'up_to_date', available: null });
    const beta = rig({ manifest: manifestOf({ channel: 'beta' }) });
    await expect(beta.service.check()).rejects.toMatchObject({ code: 'channel_mismatch' });
  });

  it('refuses install against a database newer than supported, and when this build has no real installer; no backup is taken either way', async () => {
    const newer = rig({ dbSchema: 2 });
    await newer.service.check();
    await newer.service.stage();
    await expect(newer.service.installOnRestart({ acknowledgeOutbox: true })).rejects.toMatchObject({ code: 'schema_newer_than_supported' });
    const none = rig({ installerAvailable: false });
    await none.service.check();
    await none.service.stage();
    await expect(none.service.installOnRestart({ acknowledgeOutbox: true })).rejects.toMatchObject({ code: 'installer_not_available' });
    expect(newer.log.concat(none.log)).toEqual([]);
  });

  it('skips the backup when the release declares the unchanged mirror schema; reports (does not force) minSupportedVersion', async () => {
    const r = rig({ manifest: manifestOf({ mirrorSchemaVersion: 1, minSupportedVersion: '0.1.5' }) });
    expect((await r.service.check()).available).toMatchObject({ mirrorSchemaChange: false, belowMinSupported: true });
    await r.service.stage();
    await r.service.installOnRestart({ acknowledgeOutbox: false });
    expect(r.log).toEqual(['scheduled']);
  });

  it('automatic check: no interval means no check; with an interval it still needs network permission', async () => {
    expect(await rig().service.autoCheckTick()).toBe('skipped_no_interval');
    expect(await rig({ config: { intervalSeconds: 60 }, network: false }).service.autoCheckTick()).toBe('skipped_no_permission');
    expect(await rig({ config: { intervalSeconds: 60 } }).service.autoCheckTick()).toBe('checked');
    expect(await rig({ config: { enabled: false, intervalSeconds: 60 } }).service.autoCheckTick()).toBe('skipped_disabled');
  });
});
