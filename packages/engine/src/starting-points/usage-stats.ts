import { dec, D, type Dec } from '../core/decimal';
import { missing, ok, type Result } from '../core/result';

/** One reported amount of one substance in one product, as decimal strings (percent). `central` is the single figure; otherwise `low` and `high` give a range. */
export interface ReportedAmount {
  readonly low: string;
  readonly high: string;
  readonly central: string | null;
}

export interface UsageStats {
  readonly records: number;
  readonly min: string;
  readonly median: string;
  readonly max: string;
}

/** Plain-notation text of an exact decimal (Decimal#toString switches to exponent form for tiny values, which no consumer may receive). */
function plain(value: Dec): string {
  return value.toFixed();
}

/** The one place the statistics are decided: lowest low, median of the per-record points, highest high. Exact decimals, independent of order. */
function summarise(lows: readonly Dec[], highs: readonly Dec[], unsortedPoints: readonly Dec[]): UsageStats {
  const points = [...unsortedPoints].sort((x, y) => x.comparedTo(y));
  const mid = Math.floor(points.length / 2);
  const median = points.length % 2 === 1 ? points[mid]! : points[mid - 1]!.plus(points[mid]!).div(2);
  return {
    records: points.length,
    min: plain(D.min(...lows)),
    median: plain(median),
    max: plain(D.max(...highs)),
  };
}

/**
 * E-06 reference statistics: the lowest low, the median of per-record points (the single figure, else the mid-point of the range) and the highest high.
 * Exact decimal arithmetic, independent of input order. Returns null for no records (never a zero).
 */
export function summariseUsage(amounts: readonly ReportedAmount[]): UsageStats | null {
  if (amounts.length === 0) {
    return null;
  }
  return summarise(
    amounts.map((a) => dec(a.low)),
    amounts.map((a) => dec(a.high)),
    amounts.map((a) => (a.central !== null ? dec(a.central) : dec(a.low).plus(dec(a.high)).div(2))),
  );
}

/**
 * One record as whole numbers of 10^-scale units of a weight FRACTION (0 to 1), as integer strings: `low` and `high` are the bounds the product
 * states (both its single figure when it states one) and `central` its single figure, or null when it states only a range (the median then uses
 * the mid-point of the range, as `summariseUsage` does). Whole numbers keep the hand-off exact: nothing here is a float.
 */
export interface ScaledAmount {
  readonly low: string;
  readonly high: string;
  readonly central: string | null;
}

const INTEGER = /^\d+$/;

/**
 * E-06 for a large import: the same statistics as `summariseUsage`, taking integer-scaled weight fractions and answering in percent
 * (fraction x 100, exact). `scale` is the number of decimals of the fraction one unit stands for (17 for the CPDat importer).
 * Anything that is not a non-negative integer string, a low above its high, or no record at all is reported in `missing`, never as a zero.
 */
export function summariseScaledUsage(amounts: readonly ScaledAmount[], scale: number): Result<UsageStats> {
  if (!Number.isInteger(scale) || scale < 0 || scale > 30) {
    return missing([{ property: 'scale', reason: 'scale must be a whole number from 0 to 30' }]);
  }
  if (amounts.length === 0) {
    return missing([{ property: 'amounts', reason: 'no records' }]);
  }
  const unit = new D(10).pow(scale);
  const percent = (units: string): Dec => new D(units).times(100).div(unit);
  const lows: Dec[] = [];
  const highs: Dec[] = [];
  const points: Dec[] = [];
  for (const [index, amount] of amounts.entries()) {
    for (const field of ['low', 'high', 'central'] as const) {
      const value = amount[field];
      if (!(field === 'central' && value === null) && (typeof value !== 'string' || !INTEGER.test(value))) {
        return missing([{ property: `amounts[${index}].${field}`, reason: 'expected a non-negative integer string' }]);
      }
    }
    const low = percent(amount.low);
    const high = percent(amount.high);
    if (low.gt(high)) {
      return missing([{ property: `amounts[${index}]`, reason: 'low is above high' }]);
    }
    lows.push(low);
    highs.push(high);
    points.push(amount.central !== null ? percent(amount.central) : low.plus(high).div(2));
  }
  return ok(summarise(lows, highs, points));
}
