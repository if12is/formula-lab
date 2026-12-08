import { describe, expect, it } from 'vitest';
import { COVERAGE_REASONS, deliveredCoverage } from './coverage';

// TEST-FIXTURE ids: fictional, chosen so every percentage is hand-checkable. Percent of the distinct materials used, to 0.001.
const item = (materialId: string, hasDelivered: boolean) => ({ materialId, hasDelivered });

describe('deliveredCoverage threshold (owner rule: quote until coverage exceeds 80 %, then delivered)', () => {
  const cover = (covered: number, total: number) => Array.from({ length: total }, (_, i) => item(`m${i}`, i < covered));

  it('exactly 80 % (4 of 5) is NOT above the threshold; 5 of 6 = 83.333 % is', () => {
    const four = deliveredCoverage(cover(4, 5), '80');
    expect(four.ok && [four.value.coveragePct, four.value.thresholdPct, four.value.thresholdExceeded]).toEqual(['80.000', '80', false]);
    const five = deliveredCoverage(cover(5, 6), '80');
    expect(five.ok && [five.value.coveragePct, five.value.thresholdExceeded]).toEqual(['83.333', true]);
  });

  it('is exact on the unrounded ratio: 4001 of 5001 = 80.0 % + a hair is above 80, though it displays 80.004 (and 4000 of 5001 is below)', () => {
    // 4001 / 5001 = 0.80004 -> 80.004 %. 4000 * 100 = 400000 vs 80 * 5001 = 400080: below.
    expect((deliveredCoverage(cover(4001, 5001), '80') as { ok: true; value: { thresholdExceeded: boolean } }).value.thresholdExceeded).toBe(true);
    expect((deliveredCoverage(cover(4000, 5001), '80') as { ok: true; value: { thresholdExceeded: boolean } }).value.thresholdExceeded).toBe(false);
  });

  it('nothing used is never "above"; no threshold asked leaves the old shape untouched; a bad threshold stops with missing[]', () => {
    const none = deliveredCoverage([], '80');
    expect(none.ok && none.value.thresholdExceeded).toBe(false);
    const plain = deliveredCoverage(cover(1, 1));
    expect(plain.ok && 'thresholdExceeded' in plain.value).toBe(false);
    for (const bad of ['abc', '-1', '101', '8e1']) {
      const r = deliveredCoverage(cover(1, 1), bad);
      expect(r.ok).toBe(false);
      expect(!r.ok && r.missing[0]).toEqual({ property: 'thresholdPct', reason: COVERAGE_REASONS.THRESHOLD_INVALID });
    }
  });
});

describe('deliveredCoverage', () => {
  it('3 of 4 distinct materials with a complete delivered cost = 75.000 %, the fourth is listed', () => {
    const r = deliveredCoverage([item('a', true), item('b', true), item('c', true), item('d', false)]);
    expect(r.ok && r.value).toEqual({ used: '4', covered: '3', uncovered: ['d'], coveragePct: '75.000' });
  });

  it('1 of 3 = 33.333 % (rounded once, half-even, at the display step) and 2 of 3 = 66.667 %', () => {
    const one = deliveredCoverage([item('a', true), item('b', false), item('c', false)]);
    const two = deliveredCoverage([item('a', true), item('b', true), item('c', false)]);
    expect(one.ok && one.value.coveragePct).toBe('33.333');
    expect(two.ok && two.value.coveragePct).toBe('66.667');
  });

  it('a material used by several formulas counts once: [a, a, b(no)] is 1 of 2 = 50.000 %', () => {
    const r = deliveredCoverage([item('a', true), item('a', true), item('b', false)]);
    expect(r.ok && [r.value.used, r.value.covered, r.value.coveragePct]).toEqual(['2', '1', '50.000']);
  });

  it('all covered = 100.000 %, none covered = 0.000 % (a real zero: materials are used and none is ready)', () => {
    const all = deliveredCoverage([item('a', true)]);
    expect(all.ok && all.value.coveragePct).toBe('100.000');
    const none = deliveredCoverage([item('a', false), item('b', false)]);
    expect(none.ok && [none.value.coveragePct, none.value.uncovered]).toEqual(['0.000', ['a', 'b']]);
  });

  it('nothing used => null percentage with a warning, never 0 %', () => {
    const r = deliveredCoverage([]);
    expect(r.ok && r.value).toEqual({ used: '0', covered: '0', uncovered: [], coveragePct: null });
    expect(r.warnings).toEqual([COVERAGE_REASONS.NOTHING_USED]);
  });

  it('the same material flagged both ways, a blank id and a non-boolean flag are reported, not guessed', () => {
    const conflict = deliveredCoverage([item('a', true), item('a', false)]);
    expect(!conflict.ok && conflict.missing.map((gap) => gap.reason)).toEqual([COVERAGE_REASONS.FLAG_CONFLICT]);
    const bad = deliveredCoverage([item('', true), { materialId: 'x', hasDelivered: 'yes' as unknown as boolean }]);
    expect(!bad.ok && bad.missing.map((gap) => gap.reason)).toEqual([COVERAGE_REASONS.ID_INVALID, COVERAGE_REASONS.FLAG_INVALID]);
  });
});
