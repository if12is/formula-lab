/**
 * H-04: the reject / breakage % of a packaging component, observed in finished production batches.
 *
 *   reject % = Σ (consumed − usable) ÷ Σ consumed × 100
 *
 * `consumed` is the count the operator recorded as taken from stock for the batch; `usable` is what the finished units account for:
 * the batch's planned count of the component × units actually made ÷ units planned (the plan is taken as the exact need, with no
 * allowance inside it: HUMAN-TODO H-04). Only completed batches with all four figures are observations. An observation that says more was
 * usable than consumed is inconsistent: it is listed and left out (never clamped to zero), and when no consistent observation is
 * left the answer is MISSING, so the manual entry on the BOM line stays what the cost uses. Nothing is defaulted.
 *
 * Confidence: figures counted on real batches get L1 like a measurement on an actual batch (lab measurements, same convention);
 * the owner may change it (HUMAN-TODO H-04).
 */
import type { MissingData, SourcedValue, TraceNode } from '../contract';
import { ENGINE_VERSION } from '../contract';
import { dec } from '../core/decimal';
import { parseDec } from '../core/parse';
import { roundPercent } from '../core/round';
import { canonicalJson, sha256Hex } from '../hash';
import { inputLeaf, traced } from '../trace/trace';

export interface RejectObservationInput {
  batchId: string;
  /** Pieces taken from stock for the batch, decimal string. */
  consumed?: string;
  /** Pieces of the component the plan needs for `plannedUnits` finished units. */
  planned?: string;
  /** Finished units the plan was made for. */
  plannedUnits?: string;
  /** Finished units the batch actually made. */
  actualUnits?: string;
  /** ISO date the batch was completed. */
  completedOn: string;
}

export interface RejectObservedInput {
  materialId: string;
  observations: readonly RejectObservationInput[];
  sourceId: string;
}

export const REJECT_REASONS = {
  NO_OBSERVATIONS: 'reject.no_observations',
  INCOMPLETE: 'reject.figures_missing',
  INCONSISTENT: 'reject.usable_exceeds_consumed',
} as const;

export interface RejectObservationVerdict {
  batchId: string;
  verdict: 'used' | 'excluded';
  reason: string | null;
  consumed: string | null;
  usable: string | null;
  rejectPct: string | null;
}

export interface RejectObservedReport {
  ok: boolean;
  materialId: string;
  /** Percent, decimal string, as a SourcedValue the BOM line accepts (unit %w/w); null while missing. */
  value: SourcedValue | null;
  /** The % rounded for display and for storing on a BOM line (0.001, half-even). */
  displayPct: string | null;
  totals: { consumed: string; usable: string; batches: string } | null;
  trace: TraceNode | null;
  observations: RejectObservationVerdict[];
  missing: MissingData[];
  warnings: string[];
  inputHash: string;
  outputHash: string;
  engineVersion: string;
}

export function observedRejectPct(input: RejectObservedInput): RejectObservedReport {
  const verdicts: RejectObservationVerdict[] = [];
  const kept: { batchId: string; consumed: string; usable: string; completedOn: string }[] = [];
  for (const o of input.observations) {
    const consumed = parseDec(o.consumed);
    const planned = parseDec(o.planned);
    const plannedUnits = parseDec(o.plannedUnits);
    const actualUnits = parseDec(o.actualUnits);
    const blank: RejectObservationVerdict = { batchId: o.batchId, verdict: 'excluded', reason: null, consumed: o.consumed ?? null, usable: null, rejectPct: null };
    if (consumed === null || planned === null || plannedUnits === null || actualUnits === null || !consumed.gt(0) || !plannedUnits.gt(0) || !actualUnits.gt(0) || planned.isNegative()) {
      verdicts.push({ ...blank, reason: REJECT_REASONS.INCOMPLETE });
      continue;
    }
    const usable = planned.mul(actualUnits).div(plannedUnits);
    blank.usable = usable.toFixed();
    if (usable.gt(consumed)) {
      verdicts.push({ ...blank, reason: REJECT_REASONS.INCONSISTENT });
    } else {
      verdicts.push({ ...blank, verdict: 'used', rejectPct: consumed.minus(usable).div(consumed).mul(100).toFixed() });
      kept.push({ batchId: o.batchId, consumed: consumed.toFixed(), usable: usable.toFixed(), completedOn: o.completedOn });
    }
  }

  const warnings = verdicts.filter((v) => v.reason === REJECT_REASONS.INCONSISTENT).map((v) => `${REJECT_REASONS.INCONSISTENT}:${v.batchId}`);
  const inputHash = sha256Hex(canonicalJson({ engineVersion: ENGINE_VERSION, input: { ...input, observations: [...input.observations] } }));
  const finish = (body: Omit<RejectObservedReport, 'materialId' | 'outputHash' | 'inputHash' | 'engineVersion' | 'observations' | 'warnings'>): RejectObservedReport => ({
    ...body,
    materialId: input.materialId,
    observations: verdicts,
    warnings,
    inputHash,
    outputHash: sha256Hex(canonicalJson({ ...body, observations: verdicts, warnings })),
    engineVersion: ENGINE_VERSION,
  });

  if (kept.length === 0) {
    return finish({ ok: false, value: null, displayPct: null, totals: null, trace: null, missing: [{ materialId: input.materialId, property: 'rejectPct', reason: REJECT_REASONS.NO_OBSERVATIONS }] });
  }

  const consumed = kept.reduce((acc, k) => acc.plus(k.consumed), dec('0'));
  const usable = kept.reduce((acc, k) => acc.plus(k.usable), dec('0'));
  const lost = traced('sub', 'Σ consumed − Σ usable (pieces rejected or broken)', consumed.minus(usable), 'pc', [
    inputLeaf('Σ consumed', consumed, 'pc'),
    inputLeaf('Σ usable', usable, 'pc'),
  ]);
  const pct = consumed.minus(usable).div(consumed).mul(100);
  const node = traced('div', 'Reject % = (Σ consumed − Σ usable) ÷ Σ consumed × 100', pct, '%w/w', [lost, inputLeaf('Σ consumed', consumed, 'pc')]);
  const newest = kept.map((k) => k.completedOn).sort().pop() as string;
  const value: SourcedValue = { value: node.value, unit: '%w/w', sourceId: input.sourceId, confidence: 'L1_coa_batch', validFrom: newest };

  return finish({
    ok: true,
    value,
    displayPct: roundPercent(pct),
    totals: { consumed: consumed.toFixed(), usable: usable.toFixed(), batches: String(kept.length) },
    trace: { ...node.trace, sourceId: input.sourceId, confidence: 'L1_coa_batch' },
    missing: [],
  });
}
