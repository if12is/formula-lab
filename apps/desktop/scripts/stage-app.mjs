#!/usr/bin/env node
/**
 * Prepares stage/ for electron-builder: the built dist/ plus a package.json whose ONLY runtime dependency is `highs` (the one module the
 * esbuild/Vite bundles leave external). Everything else (engine, Vue, Taif Kit) is already inside dist/, so the installer stays small and
 * electron-builder does not have to walk the pnpm workspace.
 */
import { cpSync, existsSync, mkdirSync, readFileSync, realpathSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const stage = join(root, 'stage');
if (!existsSync(join(root, 'dist', 'main.cjs'))) {
  console.error('dist/main.cjs is missing: run `pnpm --filter @fl/desktop build` first');
  process.exit(1);
}
const pkg = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8'));
rmSync(stage, { recursive: true, force: true });
mkdirSync(stage, { recursive: true });
cpSync(join(root, 'dist'), join(stage, 'dist'), { recursive: true });
cpSync(realpathSync(join(root, 'node_modules', 'highs')), join(stage, 'node_modules', 'highs'), { recursive: true });
writeFileSync(
  join(stage, 'package.json'),
  `${JSON.stringify({
    name: 'formula-lab-desktop', productName: 'Formula Lab', version: pkg.version, description: pkg.description,
    author: 'Formula Lab', main: 'dist/main.cjs', dependencies: { highs: pkg.dependencies.highs },
  }, null, 2)}\n`,
);
// A lockfile makes electron-builder collect modules with npm inside stage/ (without one it follows the pnpm environment and walks the whole workspace).
writeFileSync(
  join(stage, 'package-lock.json'),
  `${JSON.stringify({
    name: 'formula-lab-desktop', version: pkg.version, lockfileVersion: 3, requires: true,
    packages: { '': { name: 'formula-lab-desktop', version: pkg.version, dependencies: { highs: pkg.dependencies.highs } }, 'node_modules/highs': { version: pkg.dependencies.highs } },
  }, null, 2)}\n`,
);
console.log(`staged ${pkg.version} in stage/`);
