#!/usr/bin/env node
/**
 * CI step of the desktop release: measures the installers in a folder (sha512 hex + size), writes `<channel>-<platform>-<arch>.json` and
 * SHA256SUMS.txt next to them. The manifests are uploaded to the GitHub Release; the app's feed is `releases/latest/download`.
 *
 *   node scripts/make-update-manifest.mjs --dir <artefacts> --version 1.2.3 --base-url https://github.com/<owner>/<repo>/releases/download/app-v1.2.3
 *        [--channel stable] [--min-supported 0.0.0] [--released-at <ISO>]
 */
import { createHash } from 'node:crypto';
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { buildManifests } from './update-manifest.mjs';

const args = Object.fromEntries(process.argv.slice(2).reduce((acc, v, i, all) => (v.startsWith('--') ? [...acc, [v.slice(2), all[i + 1]]] : acc), []));
for (const required of ['dir', 'version', 'base-url']) {
  if (!args[required]) {
    console.error(`missing --${required}`);
    process.exit(2);
  }
}
const dir = args.dir;
const names = readdirSync(dir).filter((n) => statSync(join(dir, n)).isFile() && !n.endsWith('.json') && !n.endsWith('.txt'));
const files = names.map((name) => {
  const bytes = readFileSync(join(dir, name));
  return { name, size: bytes.byteLength, sha512: createHash('sha512').update(bytes).digest('hex'), sha256: createHash('sha256').update(bytes).digest('hex') };
});
const manifests = buildManifests({
  version: args.version,
  channel: args.channel ?? 'stable',
  baseUrl: args['base-url'],
  releasedAt: args['released-at'] ?? new Date().toISOString().replace(/\.\d{3}Z$/, 'Z'),
  minSupportedVersion: args['min-supported'] ?? '0.0.0',
  files,
});
for (const [name, manifest] of Object.entries(manifests)) {
  writeFileSync(join(dir, name), `${JSON.stringify(manifest, null, 2)}\n`);
  console.log(`wrote ${name}`);
}
writeFileSync(join(dir, 'SHA256SUMS-desktop.txt'), files.map((f) => `${f.sha256}  ${f.name}`).join('\n') + '\n');
