#!/usr/bin/env node
/**
 * Builds apps/desktop into dist/: main.cjs + preload.cjs (esbuild, node), the renderer (Vite, base ./), and the T-04 determinism
 * harness (determinism-main.cjs + determinism.html/js). The engine and optimizer are bundled UNCHANGED from packages/*.
 * `highs` stays external: its loader reads highs.wasm from its own folder in node_modules.
 */
import { build } from 'esbuild';
import { copyFileSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const dist = join(root, 'dist');
rmSync(dist, { recursive: true, force: true });
mkdirSync(dist, { recursive: true });

// The app version has ONE source (apps/desktop/package.json) and is baked into main.cjs: `electron dist/main.cjs` would otherwise report Electron's own version.
const appVersion = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8')).version;

const common = { bundle: true, logLevel: 'warning', loader: { '.txt': 'text' }, absWorkingDir: root };
const node = { ...common, platform: 'node', format: 'cjs', target: 'node24', external: ['electron', 'highs'] };

await build({ ...node, define: { __APP_VERSION__: JSON.stringify(appVersion) }, entryPoints: ['src/electron/main.ts'], outfile: 'dist/main.cjs' });
await build({ ...node, entryPoints: ['src/electron/preload.ts'], outfile: 'dist/preload.cjs' });
await build({ ...node, entryPoints: ['src/determinism/electron-main.ts'], outfile: 'dist/determinism-main.cjs' });
await build({ ...common, platform: 'browser', format: 'iife', target: 'chrome140', entryPoints: ['src/determinism/browser-entry.ts'], outfile: 'dist/determinism-browser.js' });
copyFileSync(join(root, 'src/determinism/determinism.html'), join(dist, 'determinism.html'));
// the desktop app's package.json inside dist so `electron dist/main.cjs` knows its name
writeFileSync(join(dist, 'package.json'), `${JSON.stringify({ name: 'formula-lab-desktop', version: appVersion, main: 'main.cjs' })}\n`);

if (process.argv.includes('--no-renderer')) {
  process.exit(0);
}
const { build: viteBuild } = await import('vite');
await viteBuild({ configFile: join(root, 'vite.config.mjs'), logLevel: 'warn' });
