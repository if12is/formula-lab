import { describe, expect, it } from 'vitest';
import { DATA_QUALITY_REASONS, dataQualityShares, type UsageCount } from './data-quality';

// TEST-FIXTURE counts: fictional, chosen so every share is hand-checkable. Percentages are of the USED values (known + unknown), to 0.001.

const row = (group: string, calc: string, confidence: UsageCount['confidence'], status: UsageCount['status'], count: string): UsageCount => ({ group, calc, confidence, status, count });

describe('X-01 dataQualityShares', () => {
  it('3 L1 + 1 L2 + 4 L5 + 2 unknown = 10 used: 30 / 10 / 40 / 20 %, L1+L2 = 4 of 10 = 40 %, below L2 = 60 %, and the 5 missing are only counted', () => {
    const r = dataQualityShares([
      row('soap', 'cost_report', 'L1_coa_batch', 'known', '3'),
      row('soap', 'cost_report', 'L2_supplier_tds', 'known', '1'),
      row('soap', 'cost_report', 'L5_reference', 'known', '4'),
      row('soap', 'cost_report', null, 'unknown', '2'),
      row('soap', 'cost_report', null, 'missing', '5'),
    ]);
    expect(r.ok).toBe(true);
    if (!r.ok) {
      return;
    }
    const all = r.value.overall;
    expect([all.used, all.known, all.unknown, all.missing]).toEqual(['10', '8', '2', '5']);
    expect(all.levels.filter((level) => level.count !== '0').map((level) => [level.confidence, level.count, level.sharePct])).toEqual([
      ['L1_coa_batch', '3', '30.000'],
      ['L2_supplier_tds', '1', '10.000'],
      ['L5_reference', '4', '40.000'],
    ]);
    expect([all.unknownSharePct, all.l1l2Count, all.l1l2SharePct, all.belowL2SharePct]).toEqual(['20.000', '4', '40.000', '60.000']);
  });

  it('1 L1 + 2 L7 of 3 used: 33.333 % and 66.667 % (rounded once, half-even, at the display step), never a float', () => {
    const r = dataQualityShares([row('a', 'compliance', 'L1_coa_batch', 'known', '1'), row('a', 'compliance', 'L7_estimate', 'known', '2')]);
    expect(r.ok && r.value.overall.levels.map((level) => level.sharePct)).toEqual(['33.333', '0.000', '0.000', '0.000', '0.000', '0.000', '66.667']);
    expect(r.ok && r.value.overall.l1l2SharePct).toBe('33.333');
    expect(r.ok && r.value.overall.belowL2SharePct).toBe('66.667');
  });

  it('a very large count stays exact: 9007199254740993 L1 of 9007199254740993 + 1 L3 keeps its exact count (9007199254740993, which a float cannot hold) and is 100.000 % after the single display rounding', () => {
    const r = dataQualityShares([row('a', 'x', 'L1_coa_batch', 'known', '9007199254740993'), row('a', 'x', 'L3_standard', 'known', '1')]);
    expect(r.ok && [r.value.overall.used, r.value.overall.levels[0]?.count, r.value.overall.levels[0]?.sharePct]).toEqual(['9007199254740994', '9007199254740993', '100.000']);
  });

  it('only missing rows: no value was used, so every share is null (not 0 %) and the answer says nothing was used', () => {
    const r = dataQualityShares([row('a', 'batch_actual_cost', null, 'missing', '2')]);
    expect(r.ok && [r.value.overall.used, r.value.overall.missing, r.value.overall.l1l2SharePct, r.value.overall.unknownSharePct, r.value.overall.levels[0]?.sharePct]).toEqual(['0', '2', null, null, null]);
    expect(r.warnings).toEqual([DATA_QUALITY_REASONS.NOTHING_USED]);
  });

  it('splits by group, by calculation and by (group, calculation) with the same arithmetic', () => {
    const r = dataQualityShares([
      row('soap', 'cost_report', 'L1_coa_batch', 'known', '2'),
      row('shampoo', 'cost_report', 'L7_estimate', 'known', '1'),
      row('shampoo', 'cost_report', 'L1_coa_batch', 'known', '1'),
      row('soap', 'compliance', 'L3_standard', 'known', '4'),
    ]);
    expect(r.ok).toBe(true);
    if (!r.ok) {
      return;
    }
    // overall: 8 used, 3 L1 -> 37.5 %; soap: 6 used, 2 L1 -> 33.333 %; shampoo: 2 used, 1 L1 -> 50 %; cost_report: 4 used, 3 L1 -> 75 %.
    expect(r.value.overall.levels[0]?.sharePct).toBe('37.500');
    expect(r.value.byGroup['soap']?.levels[0]?.sharePct).toBe('33.333');
    expect(r.value.byGroup['shampoo']?.levels[0]?.sharePct).toBe('50.000');
    expect(r.value.byCalc['cost_report']?.levels[0]?.sharePct).toBe('75.000');
    expect(r.value.cells['soap|compliance']?.levels[2]?.sharePct).toBe('100.000');
    expect(Object.keys(r.value.byGroup)).toEqual(['shampoo', 'soap']);
  });

  it('the input hash does not depend on the order of the rows and changes when a count changes', () => {
    const a = row('a', 'x', 'L1_coa_batch', 'known', '1');
    const b = row('b', 'y', null, 'unknown', '2');
    const h = (rows: UsageCount[]): string | undefined => {
      const r = dataQualityShares(rows);
      return r.ok ? r.value.inputHash : undefined;
    };
    expect(h([a, b])).toBe(h([b, a]));
    expect(h([a, b])).not.toBe(h([a, { ...b, count: '3' }]));
    expect(h([a, b])).toMatch(/^[0-9a-f]{64}$/);
  });

  it('refuses rows it cannot count: a fraction, an unknown status, a known value with no level, a level on a missing value', () => {
    const r = dataQualityShares([
      row('a', 'x', 'L1_coa_batch', 'known', '1.5'),
      { group: 'a', calc: 'x', confidence: null, status: 'known', count: '1' },
      { group: 'a', calc: 'x', confidence: null, status: 'maybe' as UsageCount['status'], count: '1' },
      row('a', 'x', 'L2_supplier_tds', 'missing', '1'),
    ]);
    expect(!r.ok && r.missing.map((gap) => gap.reason)).toEqual([
      DATA_QUALITY_REASONS.COUNT_INVALID,
      DATA_QUALITY_REASONS.CONFIDENCE_INVALID,
      DATA_QUALITY_REASONS.STATUS_INVALID,
      DATA_QUALITY_REASONS.CONFIDENCE_NOT_ALLOWED,
    ]);
  });
});
