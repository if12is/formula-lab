import { describe, expect, it } from 'vitest';
import { batchOutcome, costComparison, describeValues, MEASUREMENT_REASONS } from './measurements';

// TEST-FIXTURE numbers: fictional costs, masses and durations, chosen so every figure is hand-checkable.

describe('W-03 costComparison', () => {
  it('48.00 before and 42.00 after: 6.00 less, -12.500 %', () => {
    const r = costComparison({ before: '48.00', after: '42.00' });
    expect(r.ok && [r.value.delta, r.value.deltaPct, r.value.direction]).toEqual(['-6', '-12.500', 'lower']);
  });

  it('30 before and 31 after: 1 more, 3.333 % (rounded once, half-even, to 0.001)', () => {
    const r = costComparison({ before: '30', after: '31' });
    expect(r.ok && [r.value.delta, r.value.deltaPct, r.value.direction]).toEqual(['1', '3.333', 'higher']);
  });

  it('equal costs: delta 0 and 0.000 %, direction same (a real measured zero, not a missing figure)', () => {
    const r = costComparison({ before: '25.5', after: '25.50' });
    expect(r.ok && [r.value.delta, r.value.deltaPct, r.value.direction]).toEqual(['0', '0.000', 'same']);
  });

  it('a before cost that was not recorded, or is zero, is missing (never a comparison against 0)', () => {
    const none = costComparison({ before: null, after: '10' });
    const zero = costComparison({ before: '0', after: '10' });
    expect(!none.ok && none.missing).toEqual([{ property: 'before', reason: MEASUREMENT_REASONS.BEFORE_INVALID }]);
    expect(!zero.ok && zero.missing).toEqual([{ property: 'before', reason: MEASUREMENT_REASONS.BEFORE_NOT_POSITIVE }]);
  });
});

describe('W-03 batchOutcome', () => {
  it('lines weighed 150000 + 49999.5 + 0.5 = 200000 g charged, waste 3000 g -> 1.500 %; planned 500 units, made 480 -> yield 96.000 %', () => {
    const r = batchOutcome({ weighedLinesG: ['150000', '49999.5', '0.5'], actualWasteG: '3000', plannedUnits: '500', actualUnits: '480' });
    expect(r.ok && [r.value.wastePct, r.value.yieldPct, r.value.gaps]).toEqual(['1.500', '96.000', []]);
  });

  it('only the waste was recorded: the waste is measured, the yield is null with its reason (not 0, not 100)', () => {
    const r = batchOutcome({ weighedLinesG: ['600', '400'], actualWasteG: '25', plannedUnits: null, actualUnits: '10' });
    expect(r.ok && [r.value.wastePct, r.value.yieldPct, r.value.gaps]).toEqual(['2.500', null, [{ property: 'plannedUnits', reason: MEASUREMENT_REASONS.PLANNED_UNITS_NOT_RECORDED }]]);
  });

  it('a recorded waste of 0 g is a measurement (0.000 %), and a yield above 100 % is kept as it is (105 of 100 = 105.000 %)', () => {
    const r = batchOutcome({ weighedLinesG: ['1000'], actualWasteG: '0', plannedUnits: '100', actualUnits: '105' });
    expect(r.ok && [r.value.wastePct, r.value.yieldPct]).toEqual(['0.000', '105.000']);
  });

  it('a line that was never weighed makes the charged mass unknown: the waste is missing (never computed on part of the batch)', () => {
    const r = batchOutcome({ weighedLinesG: ['600', null], actualWasteG: '25', plannedUnits: '10', actualUnits: '9' });
    expect(r.ok && [r.value.wastePct, r.value.yieldPct, r.value.gaps]).toEqual([null, '90.000', [{ property: 'weighedLinesG', reason: MEASUREMENT_REASONS.LINE_NOT_WEIGHED }]]);
  });

  it('nothing recorded is missing with every reason, never a pair of zeros', () => {
    const r = batchOutcome({ weighedLinesG: ['1000'], actualWasteG: null, plannedUnits: null, actualUnits: null });
    expect(!r.ok && r.missing.map((gap) => gap.reason)).toEqual([
      MEASUREMENT_REASONS.WASTE_NOT_RECORDED,
      MEASUREMENT_REASONS.PLANNED_UNITS_NOT_RECORDED,
      MEASUREMENT_REASONS.NOTHING_RECORDED,
    ]);
  });
});

describe('W-03 describeValues', () => {
  it('values 12.5, 7.25, 30 (odd count): n 3, min 7.25, max 30, mean 16.583 (49.75 / 3), median 12.5', () => {
    const r = describeValues({ values: ['12.5', '7.25', '30'], step: '0.001' });
    expect(r.ok && r.value).toEqual({ n: '3', min: '7.250', max: '30.000', mean: '16.583', median: '12.500' });
  });

  it('values 10, 20, 30, 50 (even count): median is the mean of the middle two = 25, mean 27.5', () => {
    const r = describeValues({ values: ['50', '10', '30', '20'], step: '0.1' });
    expect(r.ok && [r.value.median, r.value.mean, r.value.min, r.value.max]).toEqual(['25.0', '27.5', '10.0', '50.0']);
  });

  it('a single value is its own min, max, mean and median', () => {
    const r = describeValues({ values: ['4.2'], step: '0.01' });
    expect(r.ok && r.value).toEqual({ n: '1', min: '4.20', max: '4.20', mean: '4.20', median: '4.20' });
  });

  it('no values, a bad value or a bad step is missing', () => {
    expect(!describeValues({ values: [], step: '0.1' }).ok).toBe(true);
    const bad = describeValues({ values: ['1', 'x'], step: '0.1' });
    expect(!bad.ok && bad.missing).toEqual([{ property: 'values[1]', reason: MEASUREMENT_REASONS.VALUE_INVALID }]);
    const step = describeValues({ values: ['1'], step: '0' });
    expect(!step.ok && step.missing[0]?.reason).toBe(MEASUREMENT_REASONS.STEP_INVALID);
  });
});
