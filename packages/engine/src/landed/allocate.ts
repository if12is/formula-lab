/**
 * G-07: exact allocation of ONE shipment charge over the shipment's lines (largest-remainder method).
 *
 * The charge total is split in whole minor units (`places` decimals of the charge currency, 2 by default), so every share is an amount that
 * can be written on a document and the shares add up to EXACTLY the total (never a cent lost or created by rounding):
 *   1. each line's exact share = total × weight ÷ Σ weights; its whole-unit part is kept (floor);
 *   2. the units left over (always fewer than the number of lines) go one each to the lines with the largest fractional remainder;
 *   3. equal remainders are broken by the LOWEST line index (the order the lines are given in), so the same input always gives the same split.
 * Weights are exact decimals (value, kg, litres or a count: the basis is the caller's choice); a line with weight 0 never receives a unit
 * unless it has the largest remainder, which a zero weight cannot have. No float, no clock.
 */
import { D, dec, isDecimalString } from '../core/decimal';
import { missing, ok, type Result } from '../core/result';

export const ALLOCATION_REASONS = {
  AMOUNT_INVALID: 'landed.charge_amount_invalid',
  AMOUNT_PRECISION: 'landed.charge_amount_precision',
  WEIGHT_INVALID: 'landed.allocation_weight_invalid',
  BASIS_ZERO: 'landed.allocation_basis_zero',
  NO_LINES: 'landed.allocation_no_lines',
} as const;

/** The default minor-unit precision of an allocated charge (2 decimals: piastres, cents). A convention for splitting money, not a regulatory figure. */
export const DEFAULT_ALLOCATION_PLACES = 2;

/**
 * Splits `total` over `weights`. Returns one decimal string per weight, each with `places` decimals, summing exactly to `total`.
 * `total` must be a non-negative decimal with at most `places` decimals (an amount with more is reported, never rounded behind the user's
 * back); weights must be non-negative decimals with a positive sum.
 */
export function allocateExact(total: string, weights: readonly string[], places: number = DEFAULT_ALLOCATION_PLACES): Result<string[]> {
  if (!Number.isInteger(places) || places < 0 || places > 8) {
    throw new RangeError('allocateExact(): places must be an integer from 0 to 8');
  }
  const gap = (reason: string): Result<string[]> => missing([{ property: 'allocation', reason }]);
  if (!isDecimalString(total) || dec(total).isNegative()) {
    return gap(ALLOCATION_REASONS.AMOUNT_INVALID);
  }
  if (weights.length === 0) {
    return gap(ALLOCATION_REASONS.NO_LINES);
  }
  if (weights.some((w) => !isDecimalString(w) || dec(w).isNegative())) {
    return gap(ALLOCATION_REASONS.WEIGHT_INVALID);
  }
  const unit = new D(10).pow(places);
  const units = dec(total).mul(unit);
  if (!units.isInteger()) {
    return gap(ALLOCATION_REASONS.AMOUNT_PRECISION);
  }
  const w = weights.map((x) => dec(x));
  const sum = w.reduce((acc, x) => acc.plus(x), new D(0));
  if (sum.lte(0)) {
    return gap(ALLOCATION_REASONS.BASIS_ZERO);
  }

  // Exact integer-unit shares: units × w ÷ sum. The remainder numerator (units × w − floor × sum) is compared exactly, no division rounding.
  const parts = w.map((x, index) => {
    const numerator = units.mul(x);
    let floor = numerator.div(sum).floor();
    if (floor.mul(sum).gt(numerator)) {
      // The quotient is rounded at 34 digits: a value just under a whole unit may have rounded up to it.
      floor = floor.minus(1);
    }
    return { index, floor, remainder: numerator.minus(floor.mul(sum)) };
  });
  const left = units.minus(parts.reduce((acc, p) => acc.plus(p.floor), new D(0))).toNumber();
  const order = [...parts].sort((a, b) => b.remainder.comparedTo(a.remainder) || a.index - b.index);
  const bonus = new Set(order.slice(0, left).map((p) => p.index));

  return ok(parts.map((p) => p.floor.plus(bonus.has(p.index) ? 1 : 0).div(unit).toFixed(places)));
}
