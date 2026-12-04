/**
 * F-13 follow-up: how much of what the approved formulas use is ready to be costed on the delivered basis. The app lists, for each distinct
 * material used in its current approved formulas, whether a complete delivered cost exists for it (every gap of its shipment closed); the engine
 * counts them and says what percentage that is. Pure Decimal, no clock, no threshold: this file never says what coverage is "high enough".
 * Nothing used => the percentage is `null` with a warning, never 0 %.
 */
import { D, dec } from '../core/decimal';
import { missing, ok, type Result } from '../core/result';
import { roundPercent } from '../core/round';
import type { MissingData } from '../contract';

export const COVERAGE_REASONS = {
  ID_INVALID: 'coverage.material_id_invalid',
  FLAG_INVALID: 'coverage.flag_invalid',
  FLAG_CONFLICT: 'coverage.flag_conflict',
  NOTHING_USED: 'coverage.nothing_used',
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
}

export function deliveredCoverage(items: readonly CoverageItem[]): Result<DeliveredCoverage> {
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
  return ok(value, used.isZero() ? [COVERAGE_REASONS.NOTHING_USED] : []);
}
