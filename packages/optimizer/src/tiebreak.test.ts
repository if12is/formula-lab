import { beforeAll, describe, expect, it } from 'vitest';
import type { Dec } from '@fl/engine';
import { buildModel, type BuildMaterial } from './build';
import { HIGHS_PRIMAL_FEASIBILITY_TOLERANCE, loadHighs } from './highs';
import { optimize, type OptimizerMaterial } from './optimize';
import { case2, mat, profile, seededShuffle } from './test-fixtures';
import { solveDeterministic, TIE_TOLERANCE } from './tiebreak';
import { dec } from './util';

beforeAll(async () => {
  await loadHighs();
});

describe('J-05 deterministic tie-breaking', () => {
  // Water is free, so A (80 EGP/kg, 40 %) and B (160 EGP/kg, 80 %) cost exactly the same per active point:
  // every split of the needed 16 active points between A and B costs 32 EGP/kg. The optimal face is a whole segment.
  const tied = (idA: string, idB: string) => ({
    profile: profile({ totalActiveMinPct: '16' }),
    materials: [mat(idA, '80', '40'), mat(idB, '160', '80'), mat('WATER', '0', '0')],
    qsMaterialId: 'WATER',
  });

  it('picks the lexicographic minimum: the alphabetically first material is used least', async () => {
    const out = await optimize(tied('A_TWIN', 'B_TWIN'));
    // A_TWIN minimised first -> 0; B_TWIN = 16/0.8 = 20; water 80; cost 20·160/100 = 32
    expect(out.formula.map((l) => [l.materialId, l.percentWW])).toEqual([['WATER', '80.000'], ['B_TWIN', '20.000']]);
    expect(out.costPerKg).toBe('32');
  });

  it('the choice follows the id order, not the cost structure', async () => {
    const out = await optimize(tied('B_TWIN', 'A_TWIN')); // now A_TWIN is the 160 EGP/kg, 80 % material
    // A_TWIN (alphabetically first) minimised -> 0; B_TWIN (80 EGP/kg, 40 %) = 16/0.4 = 40; water 60; cost 40·80/100 = 32
    expect(out.formula.map((l) => [l.materialId, l.percentWW])).toEqual([['WATER', '60.000'], ['B_TWIN', '40.000']]);
    expect(out.costPerKg).toBe('32');
  });

  it('permuting the input material order gives the identical solution and hashes', async () => {
    const base = tied('A_TWIN', 'B_TWIN');
    const ref = await optimize(base);
    for (let seed = 1; seed <= 12; seed += 1) {
      const out = await optimize({ ...base, materials: seededShuffle(base.materials, seed) });
      expect(out.formula).toEqual(ref.formula);
      expect(out.inputHash).toBe(ref.inputHash);
      expect(out.outputHash).toBe(ref.outputHash);
    }
  });

  it('shuffled inputs and repeated runs give one hash on a non-degenerate case too', async () => {
    const hashes = new Set<string>();
    for (let seed = 0; seed < 10; seed += 1) {
      const input = case2();
      const out = await optimize(seed === 0 ? input : { ...input, materials: seededShuffle(input.materials, seed) });
      hashes.add(out.outputHash);
    }
    hashes.add((await optimize(case2())).outputHash);
    expect(hashes.size).toBe(1);
  });

  it('property order inside input objects does not change the hash', async () => {
    const a = await optimize(case2());
    const reordered = case2();
    reordered.materials = reordered.materials.map((m) => Object.fromEntries(Object.entries(m).reverse()) as typeof m);
    expect((await optimize(reordered)).outputHash).toBe(a.outputHash);
  });
});

/**
 * BF-1 (found by the T-05 e2e): the tie-break tolerance (1e-9) was below HiGHS's own feasibility tolerance (1e-7), so a stage vertex recovered
 * from HiGHS's basis carried a violation larger than the slack the next stage's caps allowed, the caps became jointly infeasible and the whole
 * tier solve failed with `tiebreak-stage-4:Infeasible`.
 *
 * The pool below is exactly the one of the failing e2e run (TiersDemoSeeder's water 1 / surfactant 2.2 USD x 50 = 110 / salt 3 next to
 * CoreJourneyDemoSeeder's surfactant 130 / water 2, extracted from the seeded database), ids in the order the database gave them.
 */
describe('BF-1 tie-break tolerance is tied to the solver tolerance', () => {
  const pool = [
    mat('A1_TIER_WATER', '1', '0'),
    mat('A2_TIER_SURFACTANT', '110', '50', 'surfactant'),
    mat('A3_TIER_SALT', '3', '0'),
    mat('A4_CJ_SURFACTANT', '130', '50', 'surfactant'),
    mat('A5_CJ_WATER', '2', '0'),
  ];
  const bm = (m: OptimizerMaterial): BuildMaterial => ({ materialId: m.materialId, pricePerKg: dec(m.price?.value ?? 'NaN'), activePct: dec(m.activeMatterPct?.value ?? 'NaN'), functions: [] });
  const tierModel = () => buildModel({ profile: profile({ totalActiveMinPct: '10' }), materials: pool.map(bm), qsMaterialId: 'A1_TIER_WATER', targetCostCapPerKg: null });

  it('the reproduction: the failing pool now solves to the hand-computed optimum, with the complete tie-break and no warning', async () => {
    // Active >= 10 %: 20 % of the 110 / 50 % surfactant (0.5 x 20 = 10) + 80 % water = 0.2 x 110 + 0.8 x 1 = 22 + 0.8 = 22.8 EGP/kg.
    // Salt (0 % active, dearer than water) and the 130 surfactant are dominated, so the lexicographic minimum is unique: 80 / 20 / 0 / 0 / 0.
    const out = await optimize({ profile: profile({ totalActiveMinPct: '10' }), materials: pool, qsMaterialId: 'A1_TIER_WATER' });
    expect(out.status).toBe('optimal');
    expect(out.errors).toEqual([]);
    expect(out.costPerKg).toBe('22.8');
    expect(out.formula.map((l) => [l.materialId, l.percentWW])).toEqual([['A1_TIER_WATER', '80.000'], ['A2_TIER_SURFACTANT', '20.000']]);
    expect(out.warnings).not.toContain('optimizer.warning.tiebreak_incomplete');
    const direct = solveDeterministic(tierModel());
    expect(direct.status === 'optimal' && direct.tieBreak).toEqual({ completedStages: 5, totalStages: 5, failedStage: null, failedStatus: null });
  });

  it('the old 1e-9 slack is what broke it: stage 4 is numerically infeasible there, and the chain falls back to the previous stage on the record', () => {
    const res = solveDeterministic(tierModel(), undefined, '0.000000001');
    expect(res.status).toBe('optimal');
    if (res.status !== 'optimal') {
      return;
    }
    // Stages 0-3 completed; stage 4 (x4, the 2 EGP/kg water) was Infeasible, so the stage-3 vertex is kept and the failure is reported.
    expect(res.tieBreak.completedStages).toBe(4);
    expect(res.tieBreak.failedStage).toBe(4);
    expect(res.tieBreak.failedStatus).toBe('Infeasible');
    // The kept vertex is still the hand-computed one to within the slack: water 80, surfactant 20, the rest 0.
    const near = (v: Dec | undefined, x: string): boolean => (v ?? dec('NaN')).minus(x).abs().lt('0.000001');
    expect([0, 1, 2, 3, 4].map((i) => near(res.values[i], ['80', '20', '0', '0', '0'][i] as string))).toEqual([true, true, true, true, true]);
  });

  it('the tolerance is 10 x the solver feasibility tolerance and stays far below the 0.001 rounding step', () => {
    expect(dec(TIE_TOLERANCE).eq(dec(HIGHS_PRIMAL_FEASIBILITY_TOLERANCE).mul(10))).toBe(true);
    expect(dec(TIE_TOLERANCE).gt(dec(HIGHS_PRIMAL_FEASIBILITY_TOLERANCE))).toBe(true);
    expect(dec(TIE_TOLERANCE).lt('0.00001')).toBe(true);
  });

  it('a three-way cost tie (every split costs 32 EGP/kg) still resolves lexicographically with the wider slack', async () => {
    // A (80 EGP/kg, 40 %), B (160, 80 %), C (120, 60 %): all cost 2 EGP per active point, free water. Active >= 16 -> 32 EGP/kg for every split.
    // Lexicographic: A min = 0, then B min = 0, so 0.6 C = 16 -> C = 26.666..., water = 73.333...; cost 26.667 x 1.2 = 32.0004 -> exact 32.
    const out = await optimize({
      profile: profile({ totalActiveMinPct: '16' }),
      materials: [mat('A_TWIN', '80', '40'), mat('B_TWIN', '160', '80'), mat('C_TWIN', '120', '60'), mat('WATER', '0', '0')],
      qsMaterialId: 'WATER',
    });
    expect(out.status).toBe('optimal');
    expect(out.formula.map((l) => [l.materialId, l.percentWW])).toEqual([['WATER', '73.333'], ['C_TWIN', '26.667']]);
    expect(out.warnings).not.toContain('optimizer.warning.tiebreak_incomplete');
  });

  it('shuffling the failing pool gives one answer and one hash (deterministic after the fix)', async () => {
    const input = { profile: profile({ totalActiveMinPct: '10' }), materials: pool, qsMaterialId: 'A1_TIER_WATER' };
    const ref = await optimize(input);
    for (let seed = 1; seed <= 8; seed += 1) {
      const out = await optimize({ ...input, materials: seededShuffle(pool, seed) });
      expect(out.outputHash).toBe(ref.outputHash);
    }
  });
});
