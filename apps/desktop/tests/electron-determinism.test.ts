/**
 * T-04 (Electron part): the engine corpus and the optimizer's hand case 2 run inside the real Electron binary (main process =
 * Node 24/V8; renderer = Chromium, no Node) and must equal both the pinned digests and what this Node process computes.
 * Needs the Electron binary (node node_modules/electron/install.js) and a display (xvfb-run is used when DISPLAY is unset).
 */
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { beforeAll, describe, expect, it } from 'vitest';
import { calculateHashes, computeCorpus } from '../../../packages/engine/tests/determinism/corpus';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const pinned = JSON.parse(readFileSync(join(root, '../../packages/engine/tests/determinism/corpus.hashes.json'), 'utf8')) as Record<string, string>;

interface Part { corpus: Record<string, string>; calculate: { inputHash: string; outputHash: string } }
interface Report { electron: string; chrome: string; node: string; main: Part; renderer: { report: Part; runtime: { hasProcess: boolean; userAgent: string } }; optimizer: { status: string; costPerKg: string; formula: { materialId: string; percentWW: string }[] } }

let report: Report;

beforeAll(() => {
  const build = spawnSync('node', ['scripts/build.mjs', '--no-renderer'], { cwd: root, encoding: 'utf8' });
  expect(build.status, build.stderr).toBe(0);
  const electron = join(root, 'node_modules/.bin/electron');
  expect(existsSync(electron), 'Electron binary missing: run node node_modules/electron/install.js').toBe(true);
  const args = [join(root, 'dist/determinism-main.cjs'), '--no-sandbox'];
  const env = { ...process.env, NODE_OPTIONS: '' };
  const run = process.env.DISPLAY ? spawnSync(electron, args, { cwd: root, env, encoding: 'utf8' }) : spawnSync('xvfb-run', ['-a', electron, ...args], { cwd: root, env, encoding: 'utf8' });
  const line = run.stdout.split('\n').find((l) => l.startsWith('DETERMINISM_REPORT '));
  expect(line, `no report line; stderr: ${run.stderr.slice(0, 500)}`).toBeDefined();
  report = JSON.parse((line as string).slice('DETERMINISM_REPORT '.length)) as Report;
}, 120_000);

describe('T-04 inside Electron', () => {
  it('main process (Node/V8) corpus equals the pinned digests and this Node run', () => {
    const node = computeCorpus();
    for (const name of Object.keys(pinned)) {
      expect(report.main.corpus[name], name).toBe(pinned[name]);
      expect(report.main.corpus[name], name).toBe(node[name]);
    }
  });

  it('renderer (Chromium, no Node) corpus equals the pinned digests', () => {
    expect(report.renderer.runtime.hasProcess).toBe(false);
    for (const name of Object.keys(pinned)) {
      expect(report.renderer.report.corpus[name], name).toBe(pinned[name]);
    }
  });

  it('calculate() input/output hashes are identical in Node, Electron main and Electron renderer', () => {
    const node = calculateHashes();
    expect(report.main.calculate).toEqual(node);
    expect(report.renderer.report.calculate).toEqual(node);
  });

  it('HiGHS WASM in Electron solves hand case 2: cost 26.225, S1 22.5, S2 5, water 72.5', () => {
    expect(report.optimizer.status).toBe('optimal');
    expect(Number(report.optimizer.costPerKg)).toBe(26.225);
    const byId = Object.fromEntries(report.optimizer.formula.map((l) => [l.materialId, Number(l.percentWW)]));
    expect(byId).toEqual({ S1: 22.5, S2: 5, WATER: 72.5 });
  });
});
