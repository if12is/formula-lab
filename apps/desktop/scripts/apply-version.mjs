#!/usr/bin/env node
/**
 * CI: writes the release version (from the git tag) into apps/desktop/package.json before the build bakes it in. The repository keeps
 * its own version; only the CI checkout is changed. `node scripts/apply-version.mjs 1.2.3` (a leading `app-v` / `v` is accepted).
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const version = (process.argv[2] ?? '').replace(/^(app-)?v/, '');
if (!/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-[0-9A-Za-z.-]+)?$/.test(version)) {
  console.error(`not a semantic version: "${process.argv[2] ?? ''}"`);
  process.exit(2);
}
const file = join(dirname(fileURLToPath(import.meta.url)), '..', 'package.json');
const pkg = JSON.parse(readFileSync(file, 'utf8'));
pkg.version = version;
writeFileSync(file, `${JSON.stringify(pkg, null, 2)}\n`);
console.log(`desktop version = ${version}`);
