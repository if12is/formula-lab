import { describe, expect, it } from 'vitest';
import { allocateExact } from './allocate';

const sum = (xs: string[]): string => xs.reduce((a, x) => a + Math.round(Number(x) * 100), 0).toString();

describe('G-07 allocateExact (largest remainder)', () => {
  it('case 1: 100.00 over three equal weights = 33.34 + 33.33 + 33.33 (the spare unit goes to the lowest index on a tie)', () => {
    const r = allocateExact('100.00', ['1', '1', '1']);
    expect(r.ok && r.value).toEqual(['33.34', '33.33', '33.33']);
  });

  it('case 2: 10.00 over 1 : 2 : 4 = 1.43 + 2.86 + 5.71 (exact 1.4286, 2.8571, 5.7143; the two spare units go to the two largest remainders)', () => {
    const r = allocateExact('10.00', ['1', '2', '4']);
    expect(r.ok && r.value).toEqual(['1.43', '2.86', '5.71']);
    expect(r.ok && sum(r.value)).toBe('1000');
  });

  it('case 3: a zero weight gets nothing and decimal weights are exact: 5.00 over 0 : 0.5 : 1.5 = 0.00 + 1.25 + 3.75', () => {
    const r = allocateExact('5.00', ['0', '0.5', '1.5']);
    expect(r.ok && r.value).toEqual(['0.00', '1.25', '3.75']);
  });

  it('case 4: one cent over three lines goes to the first line only, and a larger remainder beats a lower index', () => {
    const one = allocateExact('0.01', ['1', '1', '1']);
    expect(one.ok && one.value).toEqual(['0.01', '0.00', '0.00']);
    // 1.00 over 1 : 1 : 3 -> exact 20, 20, 60 units, no remainder
    const exact = allocateExact('1.00', ['1', '1', '3']);
    expect(exact.ok && exact.value).toEqual(['0.20', '0.20', '0.60']);
    // 0.02 over 2 : 1 : 2 -> exact 0.8, 0.4, 0.8 units: floors 0,0,0, two spare units to the largest remainders (index 0 and 2)
    const bigger = allocateExact('0.02', ['2', '1', '2']);
    expect(bigger.ok && bigger.value).toEqual(['0.01', '0.00', '0.01']);
  });

  it('case 5: the precision is the caller\'s: 100 over three equal weights at 0 places = 34 + 33 + 33; at 3 places 33.334 + 33.333 + 33.333', () => {
    const whole = allocateExact('100', ['1', '1', '1'], 0);
    expect(whole.ok && whole.value).toEqual(['34', '33', '33']);
    const fine = allocateExact('100.000', ['1', '1', '1'], 3);
    expect(fine.ok && fine.value).toEqual(['33.334', '33.333', '33.333']);
  });

  it('case 6: the same input always gives the same split (deterministic)', () => {
    const a = allocateExact('77.77', ['3', '3', '3', '3', '3', '3', '3']);
    const b = allocateExact('77.77', ['3', '3', '3', '3', '3', '3', '3']);
    expect(a).toEqual(b);
    expect(a.ok && sum(a.value)).toBe('7777');
  });

  it('gaps: an amount with more decimals than the precision, an all-zero basis, a negative or malformed weight, no lines', () => {
    const reasons = (r: ReturnType<typeof allocateExact>): string[] => (r.ok ? [] : r.missing.map((m) => m.reason));
    expect(reasons(allocateExact('10.005', ['1', '1']))).toEqual(['landed.charge_amount_precision']);
    expect(reasons(allocateExact('10.00', ['0', '0']))).toEqual(['landed.allocation_basis_zero']);
    expect(reasons(allocateExact('10.00', ['1', '-1']))).toEqual(['landed.allocation_weight_invalid']);
    expect(reasons(allocateExact('10.00', ['1', 'abc']))).toEqual(['landed.allocation_weight_invalid']);
    expect(reasons(allocateExact('-1.00', ['1']))).toEqual(['landed.charge_amount_invalid']);
    expect(reasons(allocateExact('10.00', []))).toEqual(['landed.allocation_no_lines']);
    expect(() => allocateExact('1', ['1'], 9)).toThrow(RangeError);
  });
});
