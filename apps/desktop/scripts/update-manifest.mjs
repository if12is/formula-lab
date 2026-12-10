/**
 * Builds the per-target update manifests the desktop app reads (src/update/manifest.ts, "Update contract" in plan/02-specs/desktop-offline.md).
 * Pure: takes the already-measured files, returns `{ '<channel>-<platform>-<arch>.json': manifest }`. The CLI wrapper is make-update-manifest.mjs.
 *
 * Installer files are recognised by the artifact naming in electron-builder.yml: FormulaLab-<version>-<win|linux|mac>-<x64|arm64|x86_64>.<ext> (electron-builder calls the AppImage arch x86_64).
 *   win   -> win32-x64   the NSIS setup (.exe)        (the app runs it silently on quit)
 *   linux -> linux-x64   the .AppImage                (the app replaces the running AppImage)
 *   mac   -> darwin-<arch> the .dmg                   (unsigned: staged for a manual install, never auto-applied)
 */
const TARGETS = [
  { os: 'win', arch: 'x64', platform: 'win32', ext: '.exe' },
  { os: 'linux', arch: 'x64', archNames: ['x64', 'x86_64'], platform: 'linux', ext: '.appimage' },
  { os: 'mac', arch: 'x64', platform: 'darwin', ext: '.dmg' },
  { os: 'mac', arch: 'arm64', platform: 'darwin', ext: '.dmg' },
];

/**
 * @param {{ version: string, channel: 'stable' | 'beta', baseUrl: string, releasedAt: string, minSupportedVersion: string, mirrorSchemaVersion?: number | null,
 *           files: { name: string, sha512: string, size: number }[] }} input
 */
export function buildManifests(input) {
  const base = input.baseUrl.replace(/\/+$/, '');
  /** @type {Record<string, unknown>} */
  const out = {};
  for (const target of TARGETS) {
    const wanted = (target.archNames ?? [target.arch]).map((arch) => `-${input.version}-${target.os}-${arch}`.toLowerCase());
    const matches = input.files.filter((f) => wanted.some((w) => f.name.toLowerCase().includes(w)) && f.name.toLowerCase().endsWith(target.ext));
    if (matches.length === 0) {
      continue;
    }
    if (matches.length > 1) {
      throw new Error(`more than one installer for ${target.platform}-${target.arch}: ${matches.map((m) => m.name).join(', ')}`);
    }
    const file = /** @type {{ name: string, sha512: string, size: number }} */ (matches[0]);
    if (!/^[0-9a-f]{128}$/.test(file.sha512) || !Number.isSafeInteger(file.size) || file.size <= 0) {
      throw new Error(`bad hash or size for ${file.name}`);
    }
    const manifest = {
      version: input.version,
      channel: input.channel,
      files: [{ url: `${base}/${encodeURIComponent(file.name)}`, sha512: file.sha512, size: file.size }],
      releasedAt: input.releasedAt,
      minSupportedVersion: input.minSupportedVersion,
    };
    if (input.mirrorSchemaVersion != null) {
      manifest.mirrorSchemaVersion = input.mirrorSchemaVersion;
    }
    out[`${input.channel}-${target.platform}-${target.arch}.json`] = manifest;
  }
  if (Object.keys(out).length === 0) {
    throw new Error('no installer file matched any target');
  }
  return out;
}
