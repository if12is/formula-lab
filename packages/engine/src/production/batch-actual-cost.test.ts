import { describe, expect, it } from 'vitest';
import { batchActualCost, BATCH_COST_REASONS, type BatchActualCostInput, type BatchCostLineInput, type CostPriceCandidate } from './batch-actual-cost';

// Every figure below is hand-computed (see the comment of each case). Prices, sources and dates are TEST-FIXTURE inputs, not real data.
const price = (value: string, sourceId: string, extra: Partial<CostPriceCandidate> = {}): CostPriceCandidate => ({ value, sourceId, confidence: 'L2_supplier_tds', date: '2026-11-10', ...extra });

// 20 kg of glycerin weighed (planned 20 kg); the G-06 weighted average of the purchases is 8175 / 150 kg = 54.5 EGP/kg; the approved cost used 50.
const glycerin = (overrides: Partial<BatchCostLineInput> = {}): BatchCostLineInput => ({
  id: '1', label: 'Glycerin', kind: 'material', actual: '20000', planned: '20000', qtyUnit: 'g', costUnit: 'kg',
  prices: { purchases: price('54.5', 'src-purchases') }, absent: { delivered: 'landed.no_delivered_cost' }, calculatedUnitCost: '50', ...overrides,
});
// 10.5 kg of surfactant weighed (planned 10 kg); the delivered cost of a complete shipment is 112 EGP/kg; the approved cost used 100.
const surfactant = (overrides: Partial<BatchCostLineInput> = {}): BatchCostLineInput => ({
  id: '2', label: 'Surfactant', kind: 'material', actual: '10500', planned: '10000', qtyUnit: 'g', costUnit: 'kg',
  prices: { delivered: price('112', 'src-shipment', { ref: 'SH-1', date: '2026-10-01' }), purchases: price('99', 'src-purchases') }, calculatedUnitCost: '100', ...overrides,
});
// 1020 bottles used (planned 1000), recorded at 2.5 EGP each; the approved cost used 2.
const bottle = (overrides: Partial<BatchCostLineInput> = {}): BatchCostLineInput => ({
  id: '3', label: 'Bottle', kind: 'packaging', actual: '1020', planned: '1000', qtyUnit: 'pc', costUnit: 'pc',
  prices: { recorded: price('2.5', 'src-line') }, calculatedUnitCost: '2', ...overrides,
});
const lineOf = (report: ReturnType<typeof batchActualCost>, index: number): ReturnType<typeof batchActualCost>['lines'][number] => {
  const line = report.lines[index];
  if (line === undefined) {
    throw new Error(`no line ${index}`);
  }
  return line;
};
const input = (lines: BatchCostLineInput[], extra: Partial<BatchActualCostInput> = {}): BatchActualCostInput => ({
  lines, allowQuoteFallback: false, conversion: '300', units: '1000', calculatedUnitCost: '5', thresholdPct: null, ...extra,
});

describe('batchActualCost (Q-06)', () => {
  it('weighted-average source: 20 kg x 54.5 = 1090 against 20 x 50 = 1000: +90 (+9 %), all of it price variance', () => {
    const r = batchActualCost(input([glycerin(), surfactant(), bottle()]));
    expect(r.ok).toBe(true);
    const line = lineOf(r, 0);
    expect([line.source, line.fallback, line.unitCost, line.quantity, line.cost?.value]).toEqual(['purchases', false, '54.5', '20', '1090']);
    expect(line.skipped).toEqual([{ source: 'delivered', reason: 'landed.no_delivered_cost' }]);
    expect([line.variance?.amount.value, line.variance?.pctDisplay, line.variance?.direction]).toEqual(['90', '9.000', 'over']);
    // price variance (54.5 - 50) x 20 = 90; quantity variance (20 - 20) x 50 = 0
    expect([line.variance?.rateVariance, line.variance?.quantityVariance]).toEqual(['90', '0']);
  });

  it('delivered cost wins over the purchases average: 10.5 kg x 112 = 1176 against 10 x 100 = 1000: +176 = 126 price + 50 quantity', () => {
    const r = batchActualCost(input([glycerin(), surfactant(), bottle()]));
    const line = lineOf(r, 1);
    expect([line.source, line.unitCost, line.ref, line.pricedOn, line.cost?.value]).toEqual(['delivered', '112', 'SH-1', '2026-10-01', '1176']);
    expect(line.skipped).toEqual([]);
    expect([line.variance?.amount.value, line.variance?.pctDisplay]).toEqual(['176', '17.600']);
    // price (112 - 100) x 10.5 = 126; quantity (10.5 - 10) x 100 = 50; 126 + 50 = 176
    expect([line.variance?.rateVariance, line.variance?.quantityVariance]).toEqual(['126', '50']);
  });

  it('complete batch: materials 1090 + 1176 = 2266, packaging 1020 x 2.5 = 2550, conversion 300 = 5116; per unit 5.116 against 5: +116 (+2.32 %)', () => {
    const r = batchActualCost(input([glycerin(), surfactant(), bottle()]));
    expect(r.totals?.materials.value).toBe('2266');
    expect(r.totals?.packaging.value).toBe('2550');
    expect(r.totals?.total.value).toBe('5116');
    expect(r.totals?.perUnit.value).toBe('5.116');
    expect(r.calculated?.total.value).toBe('5000');
    expect([r.variance?.amount.value, r.variance?.pctDisplay, r.variance?.direction]).toEqual(['116', '2.320', 'over']);
    // the trace walks from the total down to a priced leaf that carries its source
    const leaves: string[] = [];
    const walk = (n: { inputs: unknown[]; sourceId?: string }): void => (n.inputs.length === 0 ? void (n.sourceId && leaves.push(n.sourceId)) : (n.inputs as (typeof n)[]).forEach(walk));
    walk(r.totals!.total.trace);
    expect(leaves).toEqual(expect.arrayContaining(['src-purchases', 'src-shipment', 'src-line']));
  });

  it('mixed sources with a gap: a line no source can price is named, nothing is totalled, and it is never zero', () => {
    const salt: BatchCostLineInput = { id: '4', label: 'Salt', kind: 'material', actual: '500', planned: '500', qtyUnit: 'g', costUnit: 'kg', prices: {}, absent: { purchases: 'purchase.no_purchases' } };
    const r = batchActualCost(input([glycerin(), surfactant(), salt, bottle()]));
    expect(r.ok).toBe(false);
    expect(r.totals).toBeNull();
    expect(r.variance).toBeNull();
    expect(r.missing).toEqual([{ materialId: '4', property: 'line.4.price', reason: BATCH_COST_REASONS.PRICE_MISSING }]);
    expect(lineOf(r, 2).skipped).toEqual([{ source: 'purchases', reason: 'purchase.no_purchases' }]);
    // the lines that could be priced are still reported, so the screen shows what resolved
    expect(lineOf(r, 0).cost?.value).toBe('1090');
    expect(lineOf(r, 2).cost).toBeNull();
  });

  it('variance sign: a batch that cost LESS than calculated is negative / "under" (10 kg x 40 = 400 against 10 x 50 = 500: -100, -20 %)', () => {
    const cheap = glycerin({ actual: '10000', planned: '10000', prices: { purchases: price('40', 'src-purchases') } });
    const r = batchActualCost(input([cheap, bottle({ actual: '1000', prices: { recorded: price('2', 'src-line') } })], { conversion: '0', calculatedUnitCost: '3' }));
    const line = lineOf(r, 0);
    expect([line.variance?.amount.value, line.variance?.pctDisplay, line.variance?.direction, line.variance?.rateVariance]).toEqual(['-100', '-20.000', 'under', '-100']);
    // total 400 + 2000 + 0 = 2400 for 1000 units = 2.4 against 3: -600 (-20 %)
    expect([r.totals?.total.value, r.variance?.amount.value, r.variance?.pctDisplay, r.variance?.direction]).toEqual(['2400', '-600', '-20.000', 'under']);
  });

  it('the threshold is an input: null gives no verdict; 2 % flags +2.32 %; 3 % passes it; an exact match is "none"', () => {
    const lines = [glycerin(), surfactant(), bottle()];
    expect(batchActualCost(input(lines, { thresholdPct: null })).variance?.verdict).toBeNull();
    expect(batchActualCost(input(lines, { thresholdPct: '2' })).variance?.verdict).toBe('exceeds');
    expect(batchActualCost(input(lines, { thresholdPct: '3' })).variance?.verdict).toBe('within');
    const exact = batchActualCost(input([glycerin({ prices: { purchases: price('50', 's') } })], { conversion: '0', calculatedUnitCost: '1', units: '1000' }));
    expect([exact.variance?.amount.value, exact.variance?.verdict]).toEqual(['0', 'none']);
    expect(batchActualCost(input(lines, { thresholdPct: 'abc' })).missing[0]?.reason).toBe(BATCH_COST_REASONS.THRESHOLD_INVALID);
  });

  it('the stored quote prices a line only when the owner enabled the fallback, and the line is flagged', () => {
    const quoted = glycerin({ prices: { quote: price('60', 'src-quote', { confidence: 'L6_community' }) } });
    const off = batchActualCost(input([quoted], { allowQuoteFallback: false }));
    expect(off.ok).toBe(false);
    expect(lineOf(off, 0).skipped.find((s) => s.source === 'quote')?.reason).toBe(BATCH_COST_REASONS.QUOTE_FALLBACK_OFF);
    const on = batchActualCost(input([quoted], { allowQuoteFallback: true, conversion: '0' }));
    expect([lineOf(on, 0).source, lineOf(on, 0).fallback, lineOf(on, 0).cost?.value]).toEqual(['quote', true, '1200']);
  });

  it('a purchases price is never replaced by the quote, even when the fallback is on', () => {
    const both = glycerin({ prices: { purchases: price('54.5', 'src-purchases'), quote: price('60', 'src-quote') } });
    const r = batchActualCost(input([both], { allowQuoteFallback: true, conversion: '0' }));
    expect([lineOf(r, 0).source, lineOf(r, 0).fallback, lineOf(r, 0).unitCost]).toEqual(['purchases', false, '54.5']);
  });

  it('an unweighed line, a missing conversion and no units are each named; a line with no calculated price still has its actual cost', () => {
    const r = batchActualCost(input([glycerin({ actual: null }), surfactant({ calculatedUnitCost: null })], { conversion: null, units: '0' }));
    expect(r.ok).toBe(false);
    expect(r.missing.map((m) => m.property)).toEqual(['line.1.quantity', 'conversion', 'units']);
    expect(lineOf(r, 1).cost?.value).toBe('1176');
    expect([lineOf(r, 1).variance, lineOf(r, 1).varianceReason]).toEqual([null, BATCH_COST_REASONS.NO_CALCULATED_PRICE]);
  });

  it('no approved unit cost: the actual cost is complete, the comparison is reported as missing with its reason', () => {
    const r = batchActualCost(input([glycerin(), bottle()], { calculatedUnitCost: null }));
    expect(r.ok).toBe(true);
    expect([r.variance, r.varianceReason]).toEqual([null, BATCH_COST_REASONS.NO_CALCULATED_COST]);
  });

  it('is deterministic: the same input gives the same hashes, a changed price a different one', () => {
    const a = batchActualCost(input([glycerin(), surfactant(), bottle()]));
    const b = batchActualCost(input([glycerin(), surfactant(), bottle()]));
    const c = batchActualCost(input([glycerin({ prices: { purchases: price('54.6', 'src-purchases') } }), surfactant(), bottle()]));
    expect([a.inputHash, a.outputHash]).toEqual([b.inputHash, b.outputHash]);
    expect(c.inputHash).not.toBe(a.inputHash);
    expect(c.outputHash).not.toBe(a.outputHash);
  });
});
