/**
 * F-11 optimizer sanity: LPs whose optimum was found OUTSIDE the optimizer, by vertex enumeration with exact fractions in
 * tests/excel-crosscheck/python/golden_recompute.py (no engine or HiGHS involved). Each title carries the hand arithmetic.
 * Review status: self_reviewed (an AI agent, not a chemist). Fictional prices and active percentages (TEST-FIXTURE).
 */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { optimize } from '../../src/optimize';
import { mat, profile } from '../../src/test-fixtures';

interface OptCase {
  id: string;
  materials: string[][];
  activeMin: string;
  forbidden: string[];
  expect: { formula: Record<string, string>; cost: string } | null;
  arith: string;
}

const file = JSON.parse(readFileSync(join(dirname(fileURLToPath(import.meta.url)), 'optimizer-cases.json'), 'utf8')) as { reviewStatus: string; cases: OptCase[] };

describe('optimizer golden (F-11): optimum recomputed independently', () => {
  it('cases are self_reviewed and cover optimal, forbidden-material and infeasible outcomes', () => {
    expect(file.reviewStatus).toBe('self_reviewed');
    expect(file.cases.length).toBeGreaterThanOrEqual(7);
    expect(file.cases.some((c) => c.expect === null)).toBe(true);
    expect(file.cases.some((c) => c.forbidden.length > 0)).toBe(true);
  });

  for (const c of file.cases) {
    it(`${c.id}: ${c.arith}`, async () => {
      const out = await optimize({
        profile: profile({ totalActiveMinPct: c.activeMin, forbiddenMaterials: c.forbidden }),
        materials: c.materials.map(([id, price, active]) => mat(id as string, price as string, active as string)),
        qsMaterialId: 'WATER',
      });
      if (c.expect === null) {
        expect(out.status).toBe('infeasible');
        expect(out.formula).toEqual([]);
        return;
      }
      expect(out.status).toBe('optimal');
      expect(Object.fromEntries(out.formula.map((l) => [l.materialId, l.percentWW]))).toEqual(c.expect.formula);
      expect(out.costPerKg).toBe(c.expect.cost);
    });
  }
});
