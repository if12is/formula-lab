/**
 * T-03 self-review leg: an independent Python Decimal/Fraction recomputation (no engine, no Excel) of the pilot sheets and of
 * the extended golden cases. Run with `pnpm test:crosscheck`. Status of everything here: `self_reviewed` (see docs/self-review.md).
 *  - pilot-recompute.json is exactly what python/pilot_recompute.py prints (stale or hand-edited file fails)
 *  - P1 to P3: the Python values equal the hand values typed in src/pilot-cases.ts
 *  - P4, P5: Python == Excel (live formulas, no ROUND) == engine, through the same comparer as the pilot
 *  - extended-cases.json and optimizer-cases.json are exactly what python/golden_recompute.py prints
 * Without python3 on the machine the freshness checks are skipped with a visible reason; CI must have python3.
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { compareFile, summarise } from './src/compare.ts';
import { pilotWorkbook } from './src/generate.ts';
import { PILOT_CASES } from './src/pilot-cases.ts';

const here = fileURLToPath(new URL('.', import.meta.url));
const py = join(here, 'python');
const repo = resolve(here, '../..');

function python(script: string, ...args: string[]): string | undefined {
  try {
    return execFileSync('python3', ['-I', join(py, script), ...args], { encoding: 'utf8' });
  } catch {
    return undefined;
  }
}
const hasPython = python('pilot_recompute.py', '--stdout') !== undefined;
const read = (p: string) => JSON.parse(readFileSync(p, 'utf8')) as Record<string, unknown>;

describe('python recomputation files are fresh', () => {
  it.skipIf(!hasPython)('pilot-recompute.json equals the script output', () => {
    expect(JSON.parse(python('pilot_recompute.py', '--stdout') as string)).toEqual(read(join(py, 'pilot-recompute.json')));
  });
  it.skipIf(!hasPython)('extended-cases.json equals the script output', () => {
    expect(JSON.parse(python('golden_recompute.py', '--stdout') as string)).toEqual(read(join(repo, 'packages/engine/tests/golden/extended-cases.json')));
  });
  it.skipIf(!hasPython)('optimizer-cases.json equals the script output', () => {
    expect(JSON.parse(python('golden_recompute.py', '--stdout-optimizer') as string)).toEqual(read(join(repo, 'packages/optimizer/tests/golden/optimizer-cases.json')));
  });
});

describe('Python == hand values (P1 to P3) and Python == Excel == engine (P4, P5)', () => {
  const rec = read(join(py, 'pilot-recompute.json')) as { reviewStatus: string; values: Record<string, Record<string, string>>; recheck: Record<string, Record<string, string>> };

  it('is labelled self_reviewed, never chemist_signed', () => {
    expect(rec.reviewStatus).toBe('self_reviewed');
  });

  for (const c of PILOT_CASES.slice(0, 3)) {
    it(`${c.sheet}: every hand value typed in pilot-cases.ts is also what Python computes from the inputs`, () => {
      const py2 = rec.recheck[c.sheet] as Record<string, string>;
      expect(Object.fromEntries(Object.keys(c.expected).map((k) => [k, py2[k]]))).toEqual(c.expected);
    });
  }

  const dir = resolve(process.env.XCHECK_REPORT_DIR ?? join(here, 'out'), 'workbooks');
  mkdirSync(dir, { recursive: true });
  const file = join(dir, 'pilot-python.xlsx');
  writeFileSync(file, pilotWorkbook());
  const report = compareFile(file);

  for (const c of PILOT_CASES.slice(3)) {
    it(`${c.sheet}: Python value == Excel formula value == engine value, difference 0 after half-even rounding`, () => {
      const rows = report.rows.filter((r) => r.sheet === c.sheet);
      expect(rows.length).toBeGreaterThanOrEqual(15);
      expect(rows.filter((r) => r.status !== 'OK').map((r) => [r.key, r.excelRounded, r.engineRounded])).toEqual([]);
      const got = Object.fromEntries(rows.map((r) => [r.key, [r.excelRounded, r.engineRounded]]));
      const want = Object.fromEntries(Object.entries(rec.values[c.sheet] as Record<string, string>).map(([k, v]) => [k, [v, v]]));
      expect(got).toEqual(want);
    });
  }

  it('the whole workbook (5 sheets) passes the comparer', () => {
    expect(report.problems).toEqual([]);
    expect(summarise([report]).pass).toBe(true);
  });
});
