/**
 * W-03: measurements of what the platform does, never benchmarks or targets. Pure Decimal, no clock: a duration arrives already measured (by the
 * app's monotonic clock at the time of the calculation) and is only described here. A figure that cannot be worked out is `missing` with the reason.
 *
 *   costComparison    the cost per kg of a formula before and after the optimizer: the difference and its percentage of the before
 *   batchOutcome      the waste and the yield of a closed batch, each only when the figures it needs were recorded
 *   describeValues    count, min, max, mean and median of a list of measured values, to a display step
 */
import type { MissingData } from '../contract';
import { D, dec, isDecimalString, type Dec } from '../core/decimal';
import { missing, ok, type Result } from '../core/result';
import { roundToStep } from '../core/round';

export const MEASUREMENT_REASONS = {
  BEFORE_INVALID: 'measurements.before_invalid',
  AFTER_INVALID: 'measurements.after_invalid',
  BEFORE_NOT_POSITIVE: 'measurements.before_not_positive',
  CHARGED_INVALID: 'measurements.charged_mass_invalid',
  LINE_NOT_WEIGHED: 'measurements.line_not_weighed',
  WASTE_NOT_RECORDED: 'measurements.waste_not_recorded',
  WASTE_INVALID: 'measurements.waste_invalid',
  PLANNED_UNITS_NOT_RECORDED: 'measurements.planned_units_not_recorded',
  ACTUAL_UNITS_NOT_RECORDED: 'measurements.actual_units_not_recorded',
  UNITS_INVALID: 'measurements.units_invalid',
  NOTHING_RECORDED: 'measurements.nothing_recorded',
  STEP_INVALID: 'measurements.step_invalid',
  NO_VALUES: 'measurements.no_values',
  VALUE_INVALID: 'measurements.value_invalid',
} as const;

const DIGITS = /^\d+(\.\d+)?$/;
const nonNegative = (value: unknown): value is string => isDecimalString(value) && DIGITS.test(value);

export interface CostComparison {
  before: string;
  after: string;
  /** after - before; negative when the optimized formula costs less per kg. */
  delta: string;
  /** delta as a percent of before, to 0.001; the sign follows delta. */
  deltaPct: string;
  direction: 'lower' | 'higher' | 'same';
}

export function costComparison(input: { before: string | null; after: string | null }): Result<CostComparison> {
  const gaps: MissingData[] = [];
  if (!nonNegative(input.before)) {
    gaps.push({ property: 'before', reason: MEASUREMENT_REASONS.BEFORE_INVALID });
  } else if (dec(input.before).lte(0)) {
    gaps.push({ property: 'before', reason: MEASUREMENT_REASONS.BEFORE_NOT_POSITIVE });
  }
  if (!nonNegative(input.after)) {
    gaps.push({ property: 'after', reason: MEASUREMENT_REASONS.AFTER_INVALID });
  }
  if (gaps.length > 0) {
    return missing(gaps);
  }
  const before = dec(input.before as string);
  const after = dec(input.after as string);
  const delta = after.minus(before);
  return ok({
    before: before.toFixed(),
    after: after.toFixed(),
    delta: delta.toFixed(),
    deltaPct: roundToStep(delta.mul(100).div(before), '0.001'),
    direction: delta.isZero() ? 'same' : delta.isNegative() ? 'lower' : 'higher',
  });
}

export interface BatchOutcomeInput {
  /** What the operator weighed of each raw-material line, grams (the charged mass is their sum); a line not weighed is null. */
  weighedLinesG: readonly (string | null)[];
  /** Waste recorded on the batch, grams; null = not recorded. */
  actualWasteG: string | null;
  /** Units the order planned; null = not recorded. */
  plannedUnits: string | null;
  /** Units the batch produced; null = not recorded. */
  actualUnits: string | null;
}

export interface BatchOutcome {
  /** Recorded waste as a percent of the charged mass; null when it or the charged mass was not recorded. */
  wastePct: string | null;
  /** Units produced as a percent of the units planned; null when either was not recorded. */
  yieldPct: string | null;
  /** Why a figure is null (never a zero). */
  gaps: MissingData[];
}

export function batchOutcome(input: BatchOutcomeInput): Result<BatchOutcome> {
  const gaps: MissingData[] = [];
  let wastePct: string | null = null;
  let yieldPct: string | null = null;

  if (input.actualWasteG === null) {
    gaps.push({ property: 'actualWasteG', reason: MEASUREMENT_REASONS.WASTE_NOT_RECORDED });
  } else if (!nonNegative(input.actualWasteG)) {
    gaps.push({ property: 'actualWasteG', reason: MEASUREMENT_REASONS.WASTE_INVALID });
  } else if (input.weighedLinesG.some((weighed) => weighed === null)) {
    gaps.push({ property: 'weighedLinesG', reason: MEASUREMENT_REASONS.LINE_NOT_WEIGHED });
  } else if (input.weighedLinesG.some((weighed) => !nonNegative(weighed))) {
    gaps.push({ property: 'weighedLinesG', reason: MEASUREMENT_REASONS.CHARGED_INVALID });
  } else {
    const charged = (input.weighedLinesG as string[]).reduce((total, weighed) => total.plus(dec(weighed)), new D(0));
    if (charged.lte(0)) {
      gaps.push({ property: 'weighedLinesG', reason: MEASUREMENT_REASONS.CHARGED_INVALID });
    } else {
      wastePct = roundToStep(dec(input.actualWasteG).mul(100).div(charged), '0.001');
    }
  }

  if (input.plannedUnits === null) {
    gaps.push({ property: 'plannedUnits', reason: MEASUREMENT_REASONS.PLANNED_UNITS_NOT_RECORDED });
  } else if (input.actualUnits === null) {
    gaps.push({ property: 'actualUnits', reason: MEASUREMENT_REASONS.ACTUAL_UNITS_NOT_RECORDED });
  } else if (!nonNegative(input.plannedUnits) || dec(input.plannedUnits).lte(0) || !nonNegative(input.actualUnits)) {
    gaps.push({ property: 'units', reason: MEASUREMENT_REASONS.UNITS_INVALID });
  } else {
    yieldPct = roundToStep(dec(input.actualUnits).mul(100).div(dec(input.plannedUnits)), '0.001');
  }

  if (wastePct === null && yieldPct === null) {
    return missing([...gaps, { property: 'batch', reason: MEASUREMENT_REASONS.NOTHING_RECORDED }]);
  }
  return ok({ wastePct, yieldPct, gaps });
}

export interface ValueDescription {
  n: string;
  min: string;
  max: string;
  mean: string;
  /** The middle value, or the mean of the two middle values when n is even. */
  median: string;
}

/** Describes a list of measured decimal strings; the figures are rounded once, to `step`, at the end. */
export function describeValues(input: { values: readonly string[]; step: string }): Result<ValueDescription> {
  if (!nonNegative(input.step) || dec(input.step).lte(0)) {
    return missing([{ property: 'step', reason: MEASUREMENT_REASONS.STEP_INVALID }]);
  }
  if (input.values.length === 0) {
    return missing([{ property: 'values', reason: MEASUREMENT_REASONS.NO_VALUES }]);
  }
  const bad = input.values.findIndex((value) => !isDecimalString(value));
  if (bad >= 0) {
    return missing([{ property: `values[${bad}]`, reason: MEASUREMENT_REASONS.VALUE_INVALID }]);
  }
  const sorted: Dec[] = input.values.map((value) => dec(value)).sort((a, b) => a.cmp(b));
  const n = sorted.length;
  const sum = sorted.reduce((total, value) => total.plus(value), new D(0));
  const middle = n % 2 === 1 ? sorted[(n - 1) / 2] as Dec : (sorted[n / 2 - 1] as Dec).plus(sorted[n / 2] as Dec).div(2);
  return ok({
    n: String(n),
    min: roundToStep(sorted[0] as Dec, input.step),
    max: roundToStep(sorted[n - 1] as Dec, input.step),
    mean: roundToStep(sum.div(n), input.step),
    median: roundToStep(middle, input.step),
  });
}
