import { dec, D, type Dec } from '../core/decimal';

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

/**
 * E-06 reference statistics: the lowest low, the median of per-record points (the single figure, else the mid-point of the range) and the highest high.
 * Exact decimal arithmetic, independent of input order. Returns null for no records (never a zero).
 */
export function summariseUsage(amounts: readonly ReportedAmount[]): UsageStats | null {
  if (amounts.length === 0) {
    return null;
  }
  const lows = amounts.map((a) => dec(a.low));
  const highs = amounts.map((a) => dec(a.high));
  const points: Dec[] = amounts
    .map((a) => (a.central !== null ? dec(a.central) : dec(a.low).plus(dec(a.high)).div(2)))
    .sort((x, y) => x.comparedTo(y));
  const mid = Math.floor(points.length / 2);
  const median = points.length % 2 === 1 ? points[mid]! : points[mid - 1]!.plus(points[mid]!).div(2);
  return {
    records: amounts.length,
    min: D.min(...lows).toString(),
    median: median.toString(),
    max: D.max(...highs).toString(),
  };
}
