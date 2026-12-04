/**
 * J-05: deterministic tie-breaking.
 *
 * Why it is needed: an LP can have a whole face of optimal solutions (e.g. two materials with the same
 * price and function). Which vertex a simplex run returns then depends on column order and pivoting.
 *
 * What we do (two layers):
 *  1. The LP text is a pure function of the data: variables are named and ordered by materialId, rows in
 *     a fixed order (build.ts). Permuting the input materials therefore yields byte-identical LP text and
 *     (HiGHS being deterministic with our fixed options) identical solutions.
 *  2. Unique optimum: after the cost solve (optimum C*), a LEXICOGRAPHIC secondary objective is applied in
 *     materialId order: add cost <= C* + tol; minimise x₀; fix x₀ <= x₀* + tol; minimise x₁; ... The
 *     lexicographic minimum of a polytope is a single point, so the answer no longer depends on the
 *     solver's path. (Weights such as Σ k·xᵢ can still tie for special k/face combinations; the
 *     sequential form cannot.) Effect: among equal-cost formulas the one using the least of the
 *     alphabetically-first materials wins, the rest is absorbed by later ids.
 *
 * Every stage's vertex is recomputed exactly from the solver's basis (exact.ts), so the cap values are
 * exact Decimals. TIE_TOLERANCE (EGP/kg for the cost cap, percent points for the fixes) has to absorb the
 * solver's own feasibility tolerance: HiGHS accepts a basis whose rows/bounds are violated by up to its
 * primal_feasibility_tolerance (HIGHS_PRIMAL_FEASIBILITY_TOLERANCE, 1e-7 by default), and the exact vertex
 * of that basis carries the violation (BF-1: a stage-3 vertex had x = -9.5e-10 and a stage-0 vertex sat
 * 1e-7 below the true minimum). With the earlier 1e-9 cap the next stage's caps were then jointly
 * infeasible by ~6e-10 and the whole tier solve failed with `tiebreak-stage-4:Infeasible`. The tolerance is
 * therefore tied to the solver's: 10 x HiGHS's own, i.e. 1e-6, still 1000 x below the 0.001 % rounding step.
 *
 * Safety net: if a stage is nevertheless numerically infeasible/unsolvable after a feasible previous stage,
 * the previous stage's vertex is kept (it is a valid, constraint-satisfying optimum of the earlier stages;
 * the final exact verification still applies), the lexicographic chain stops there and the result says so
 * (`tieBreak.completedStages < tieBreak.totalStages`). Still a pure function of the input: deterministic.
 */
import type { Dec } from '@fl/engine';
import { costObjective, type ExtraRow, type Model } from './build';
import { objectiveValue, solveExact } from './exact';
import { HIGHS_PRIMAL_FEASIBILITY_TOLERANCE, type LpSolution } from './highs';
import { dec } from './util';

/** 10 x HiGHS's primal feasibility tolerance (1e-7): the cap slack must exceed what the solver itself may violate. */
export const TIE_TOLERANCE = dec(HIGHS_PRIMAL_FEASIBILITY_TOLERANCE).mul(10).toFixed();

export type DeterministicSolve =
  | {
      status: 'optimal';
      /** Stage 1 (pure cost) solution: source of duals and reduced costs. */
      costStage: LpSolution;
      /** Unique lexicographic optimum, exact Decimals (see `exact`). */
      values: Dec[];
      /** True when every stage vertex was recovered exactly from the basis. */
      exact: boolean;
      /** Number of LP solves performed. */
      solves: number;
      /** How far the lexicographic chain got: `completedStages === totalStages` unless a stage was numerically infeasible (see header). */
      tieBreak: { completedStages: number; totalStages: number; failedStage: number | null; failedStatus: string | null };
    }
  | { status: 'infeasible' | 'error'; rawStatus: string; solves: number };

/** Cost optimum then lexicographic tie-break. */
export function solveDeterministic(model: Model, omitRows?: ReadonlySet<number>, tieTolerance: string = TIE_TOLERANCE): DeterministicSolve {
  const cost = costObjective(model);
  const n = model.variables.length;
  const withOmit = omitRows === undefined ? {} : { omitRows };
  const first = solveExact(model, cost, withOmit);
  if (first.sol.status !== 'optimal') {
    return { status: first.sol.status, rawStatus: first.sol.rawStatus, solves: 1 };
  }
  let solves = 1;
  let exact = first.exact;
  let values = first.values;
  const tol = dec(tieTolerance);
  let tieBreak: { completedStages: number; totalStages: number; failedStage: number | null; failedStatus: string | null } = { completedStages: n, totalStages: n, failedStage: null, failedStatus: null };
  const extra: ExtraRow[] = [{ sense: '<=', rhs: objectiveValue(cost, values).plus(tol), terms: cost }];
  for (let i = 0; i < n; i += 1) {
    const stage = solveExact(model, [{ v: i, coef: dec('1') }], { extraRows: extra, ...withOmit });
    solves += 1;
    if (stage.sol.status !== 'optimal') {
      // The previous stage was feasible, so this is solver numerics: keep its vertex and stop the chain here, on the record.
      tieBreak = { completedStages: i, totalStages: n, failedStage: i, failedStatus: stage.sol.rawStatus };
      break;
    }
    exact = exact && stage.exact;
    values = stage.values;
    extra.push({ sense: '<=', rhs: (values[i] ?? dec('0')).plus(tol), terms: [{ v: i, coef: dec('1') }] });
  }
  return { status: 'optimal', costStage: first.sol, values, exact, solves, tieBreak };
}
