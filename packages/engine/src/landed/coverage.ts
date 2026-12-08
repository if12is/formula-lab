/**
 * F-13 follow-up: how much of what the approved formulas use is ready to be costed on the delivered basis. The app lists, for each distinct
 * material used in its current approved formulas, whether a complete delivered cost exists for it (every gap of its shipment closed); the engine
 * counts them and says what percentage that is. Pure Decimal, no clock, no threshold: this file never says what coverage is "high enough".
 * Nothing used => the percentage is `null` with a warning, never 0 %.
 */
import { D, dec, isDecimalString, type Dec } from '../core/decimal';
import { missing, ok, type Result } from '../core/result';
import { roundPercent } from '../core/round';
import type { MissingData } from '../contract';

export const COVERAGE_REASONS = {
  ID_INVALID: 'coverage.material_id_invalid',
  FLAG_INVALID: 'coverage.flag_invalid',
  FLAG_CONFLICT: 'coverage.flag_conflict',
  NOTHING_USED: 'coverage.nothing_used',
  THRESHOLD_INVALID: 'coverage.threshold_invalid',
} as const;

export interface CoverageItem {
  materialId: string;
  /** Whether a complete delivered cost exists for the material. */
  hasDelivered: boolean;
}

export interface DeliveredCoverage {
  /** Distinct materials used, a whole number as a decimal string. */
  used: string;
  covered: string;
  /** Ids of the materials with no complete delivered cost, sorted. */
  uncovered: string[];
  /** covered / used, in percent, to the display step; null when nothing is used. */
  coveragePct: string | null;
  /** Only when a threshold was asked about: the threshold (percent) as given, and whether coverage is strictly above it (exact, on the unrounded ratio); false when nothing is used. */
  thresholdPct?: string;
  thresholdExceeded?: boolean;
}

export function deliveredCoverage(items: readonly CoverageItem[], thresholdPct?: string): Result<DeliveredCoverage> {
  const gaps: MissingData[] = [];
  const flags = new Map<string, boolean>();
  items.forEach((item, index) => {
    if (typeof item.materialId !== 'string' || item.materialId === '') {
      gaps.push({ property: `items[${index}].materialId`, reason: COVERAGE_REASONS.ID_INVALID });
      return;
    }
    if (typeof item.hasDelivered !== 'boolean') {
      gaps.push({ property: `items[${index}].hasDelivered`, reason: COVERAGE_REASONS.FLAG_INVALID });
      return;
    }
    const seen = flags.get(item.materialId);
    if (seen !== undefined && seen !== item.hasDelivered) {
      gaps.push({ property: `items[${index}].hasDelivered`, reason: COVERAGE_REASONS.FLAG_CONFLICT });
      return;
    }
    flags.set(item.materialId, item.hasDelivered);
  });
  let threshold: Dec | null = null;
  if (thresholdPct !== undefined) {
    threshold = isDecimalString(thresholdPct) ? dec(thresholdPct) : null;
    if (threshold === null || threshold.isNegative() || threshold.gt(100)) {
      gaps.push({ property: 'thresholdPct', reason: COVERAGE_REASONS.THRESHOLD_INVALID });
    }
  }
  if (gaps.length > 0) {
    return missing(gaps);
  }
  const used = new D(flags.size);
  const uncovered = [...flags.entries()].filter(([, has]) => !has).map(([id]) => id).sort((a, b) => (a < b ? -1 : a > b ? 1 : 0));
  const covered = used.minus(uncovered.length);
  const value: DeliveredCoverage = {
    used: used.toFixed(0),
    covered: covered.toFixed(0),
    uncovered,
    coveragePct: used.isZero() ? null : roundPercent(covered.mul(100).div(dec(used))),
  };
  if (threshold !== null) {
    value.thresholdPct = thresholdPct;
    // covered / used > threshold / 100  <=>  covered * 100 > threshold * used (no division, so no rounding).
    value.thresholdExceeded = !used.isZero() && covered.mul(100).gt(threshold.mul(used));
  }
  return ok(value, used.isZero() ? [COVERAGE_REASONS.NOTHING_USED] : []);
}
