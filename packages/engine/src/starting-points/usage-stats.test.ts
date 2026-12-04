import { describe, expect, it } from 'vitest';
import { summariseScaledUsage, summariseUsage, type ReportedAmount, type ScaledAmount } from './usage-stats';

const one = (v: string): ReportedAmount => ({ low: v, high: v, central: v });
const range = (low: string, high: string): ReportedAmount => ({ low, high, central: null });

describe('summariseUsage (hand-computed)', () => {
  it('odd count: 1, 3, 2 -> min 1, median 2, max 3', () => {
    expect(summariseUsage([one('1'), one('3'), one('2')])).toEqual({ records: 3, min: '1', median: '2', max: '3' });
  });

  it('even count: 1, 2, 4, 10 -> median is (2 + 4) / 2 = 3', () => {
    expect(summariseUsage([one('10'), one('1'), one('4'), one('2')])).toEqual({ records: 4, min: '1', median: '3', max: '10' });
  });

  it('ranges: [1,3] point 2, [2,6] point 4, single 5 -> min 1, median 4, max 6', () => {
    expect(summariseUsage([range('1', '3'), range('2', '6'), one('5')])).toEqual({ records: 3, min: '1', median: '4', max: '6' });
  });

  it('exact decimals with no float drift: 0.1 and 0.2 -> median 0.15', () => {
    expect(summariseUsage([one('0.2'), one('0.1')])).toEqual({ records: 2, min: '0.1', median: '0.15', max: '0.2' });
  });

  it('tiny values stay in plain notation (no exponent form): 0.00000001 -> 0.00000001', () => {
    expect(summariseUsage([one('0.00000001')])).toEqual({ records: 1, min: '0.00000001', median: '0.00000001', max: '0.00000001' });
  });

  it('no records is null, not zero', () => {
    expect(summariseUsage([])).toBeNull();
  });
});

/** A percent p is a fraction of p / 100: p x 10^15 units at scale 17 (written with three decimals of p at most). */
const units = (percent: number): string => (BigInt(Math.round(percent * 1000)) * 10n ** 12n).toString();
const scaled = (low: number, high: number, central: number | null): ScaledAmount => ({ low: units(low), high: units(high), central: central === null ? null : units(central) });
const S = 17;

describe('summariseScaledUsage: the same hand-computed cases as integer-scaled fractions (scale 17), answering in percent', () => {
  it('odd count: percents 1, 3, 2 -> min 1, median 2, max 3', () => {
    const r = summariseScaledUsage([scaled(1, 1, 1), scaled(3, 3, 3), scaled(2, 2, 2)], S);
    expect(r.ok && r.value).toEqual({ records: 3, min: '1', median: '2', max: '3' });
  });

  it('even count: 1, 2, 4, 10 -> median (2 + 4) / 2 = 3', () => {
    const r = summariseScaledUsage([scaled(10, 10, 10), scaled(1, 1, 1), scaled(4, 4, 4), scaled(2, 2, 2)], S);
    expect(r.ok && r.value).toEqual({ records: 4, min: '1', median: '3', max: '10' });
  });

  it('ranges: [1,3] point 2, [2,6] point 4, single 5 -> min 1, median 4, max 6', () => {
    const r = summariseScaledUsage([scaled(1, 3, null), scaled(2, 6, null), scaled(5, 5, 5)], S);
    expect(r.ok && r.value).toEqual({ records: 3, min: '1', median: '4', max: '6' });
  });

  it('a range with no central figure uses its exact mid-point even when it has an odd number of units: [1, 2] units -> point 1.5 units', () => {
    const r = summariseScaledUsage([{ low: '1', high: '2', central: null }], 17);
    expect(r.ok && r.value).toEqual({ records: 1, min: '0.000000000000001', median: '0.0000000000000015', max: '0.000000000000002' });
  });

  it('exact and without float drift at 17 digits: fractions 0.001 and 0.002 -> median 0.15 percent', () => {
    const r = summariseScaledUsage([{ low: '100000000000000', high: '100000000000000', central: '100000000000000' }, { low: '200000000000000', high: '200000000000000', central: '200000000000000' }], S);
    expect(r.ok && r.value).toEqual({ records: 2, min: '0.1', median: '0.15', max: '0.2' });
  });

  it('a whole fraction (10^17 units) is 100 percent, and a value above 2^53 loses nothing', () => {
    const r = summariseScaledUsage([{ low: '99999999999999999', high: '100000000000000000', central: '99999999999999999' }], S);
    expect(r.ok && r.value).toEqual({ records: 1, min: '99.999999999999999', median: '99.999999999999999', max: '100' });
  });

  it('is independent of the order of the records', () => {
    const a = [scaled(1, 3, null), scaled(2, 6, null), scaled(5, 5, 5), scaled(0.5, 0.5, 0.5)];
    expect(summariseScaledUsage([...a].reverse(), S)).toEqual(summariseScaledUsage(a, S));
  });

  it('reports what is wrong instead of a zero: no record, bad number, low above high, bad scale', () => {
    const missingOf = (r: ReturnType<typeof summariseScaledUsage>) => (r.ok ? null : r.missing.map((m) => m.property));
    expect(missingOf(summariseScaledUsage([], S))).toEqual(['amounts']);
    expect(missingOf(summariseScaledUsage([{ low: '1.5', high: '2', central: '2' }], S))).toEqual(['amounts[0].low']);
    expect(missingOf(summariseScaledUsage([{ low: '5', high: '2', central: '3' }], S))).toEqual(['amounts[0]']);
    expect(missingOf(summariseScaledUsage([scaled(1, 1, 1)], -1))).toEqual(['scale']);
  });
});
