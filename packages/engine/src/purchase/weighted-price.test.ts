import { describe, expect, it } from 'vitest';
import { dec } from '../core/decimal';
import { weightedAveragePurchasePrice, type PurchaseLineInput, type PurchasePriceInput } from './weighted-price';

// Fictional TEST inputs, chosen so every figure is exact by hand.
const DRUM = 'جركن 25 كجم';
const line = (lineId: string, over: Partial<PurchaseLineInput> = {}): PurchaseLineInput => ({
  lineId,
  purchaseId: `P-${lineId}`,
  purchaseDate: '2026-11-10',
  status: 'received',
  uom: 'كجم',
  quantity: '1',
  receivedQuantity: '1',
  unitCost: '10',
  discountAmount: '0',
  ...over,
});
const base = (lines: PurchaseLineInput[], over: Partial<PurchasePriceInput> = {}): PurchasePriceInput => ({
  materialId: 'M1',
  baseUom: 'كجم',
  baseUomKg: '1',
  conversions: { [DRUM]: '25' },
  window: {},
  lines,
  sourceId: 'SRC-SANAD',
  ...over,
});
// 2 drums x 1287.50 = 2575.00 EGP for 50 kg; 100 kg x 56.00 = 5600.00 EGP.
const drums = line('L1', { purchaseDate: '2026-10-05', uom: DRUM, quantity: '2', receivedQuantity: '2', unitCost: '1287.50' });
const loose = line('L2', { purchaseDate: '2026-11-10', uom: 'كجم', quantity: '100', receivedQuantity: '100', unitCost: '56.00' });

describe('G-06 weighted-average purchase price', () => {
  it('case 1: mixed units: 2 drums of 25 kg at 1287.50 + 100 kg at 56.00 => (2575 + 5600) / (50 + 100 kg) = 54.5 EGP/kg', () => {
    const r = weightedAveragePurchasePrice(base([drums, loose]));
    expect(r.ok).toBe(true);
    expect(r.price?.value).toBe('54.5');
    expect(r.price).toMatchObject({ unit: 'EGP', sourceId: 'SRC-SANAD', confidence: 'L2_supplier_tds', validFrom: '2026-11-10' });
    expect(r.displayPrice).toBe('54.50');
    expect(r.totals).toEqual({ kg: '150', net: '8175', linesUsed: '2' });
    expect(r.lines.map((l) => [l.lineId, l.verdict, l.kg, l.net, l.pricePerKg])).toEqual([
      ['L1', 'used', '50', '2575', '51.5'],
      ['L2', 'used', '100', '5600', '56'],
    ]);
    // The tree names each line used under the sums.
    expect(JSON.stringify(r.trace)).toContain('L1');
    expect(JSON.stringify(r.trace)).toContain('L2');
    expect(r.trace?.sourceId).toBe('SRC-SANAD');
  });

  it('case 2: a unit with no declared conversion is MISSING, not zero and not an average of the lines that converted', () => {
    const r = weightedAveragePurchasePrice(base([loose, line('L3', { uom: 'كرتونة', quantity: '4', unitCost: '300' })]));
    expect(r.ok).toBe(false);
    expect(r.price).toBeNull();
    expect(r.totals).toBeNull();
    expect(r.missing).toEqual([{ materialId: 'M1', property: 'purchase:L3:conversion', reason: 'purchase.conversion_missing' }]);
    expect(r.lines.find((l) => l.lineId === 'L3')).toMatchObject({ verdict: 'missing', reason: 'purchase.conversion_missing' });
  });

  it('case 3: window cut: from 2026-11-01 drops the October drums => 5600 / 100 = 56; to 2026-10-31 keeps only them => 2575 / 50 = 51.5', () => {
    const late = weightedAveragePurchasePrice(base([drums, loose], { window: { from: '2026-11-01' } }));
    expect(late.price?.value).toBe('56');
    expect(late.lines[0]).toMatchObject({ lineId: 'L1', verdict: 'excluded', reason: 'purchase.excluded_outside_window' });
    const early = weightedAveragePurchasePrice(base([drums, loose], { window: { to: '2026-10-31' } }));
    expect(early.price?.value).toBe('51.5');
    expect(early.price?.validFrom).toBe('2026-10-05');
    // Both ends inclusive.
    const exact = weightedAveragePurchasePrice(base([drums, loose], { window: { from: '2026-10-05', to: '2026-11-10' } }));
    expect(exact.price?.value).toBe('54.5');
  });

  it('case 4: a line discount reduces the net cost: 100 kg x 56 - 100 discount = 5500 => 55 EGP/kg', () => {
    const r = weightedAveragePurchasePrice(base([line('L2', { quantity: '100', unitCost: '56.00', discountAmount: '100.00' })]));
    expect(r.price?.value).toBe('55');
  });

  it('case 5: cancelled, returned and unreceived purchases are excluded with their reason, never counted', () => {
    const r = weightedAveragePurchasePrice(
      base([loose, line('X1', { status: 'cancelled', quantity: '1000', unitCost: '1' }), line('X2', { status: 'returned', quantity: '1000', unitCost: '1' }), line('X3', { status: 'ordered', quantity: '1000', unitCost: '1' })]),
    );
    expect(r.price?.value).toBe('56');
    expect(r.lines.map((l) => l.reason)).toEqual([null, 'purchase.excluded_cancelled', 'purchase.excluded_returned', 'purchase.excluded_not_received']);
  });

  it('case 6: nothing to average (no purchase, or every one excluded) is MISSING', () => {
    expect(weightedAveragePurchasePrice(base([])).missing).toEqual([{ materialId: 'M1', property: 'purchase_price', reason: 'purchase.no_purchases' }]);
    const r = weightedAveragePurchasePrice(base([line('X1', { status: 'cancelled' })]));
    expect(r.ok).toBe(false);
    expect(r.price).toBeNull();
  });

  it('case 7: a received line with no cost, no quantity, a foreign currency or a base unit that is not a mass is MISSING', () => {
    const gaps = (over: Partial<PurchaseLineInput>, input: Partial<PurchasePriceInput> = {}) => weightedAveragePurchasePrice(base([line('L1', over)], input)).missing.map((m) => m.reason);
    expect(gaps({ unitCost: undefined })).toEqual(['purchase.unit_cost_missing']);
    expect(gaps({ quantity: '0' })).toEqual(['purchase.quantity_missing']);
    expect(gaps({ discountAmount: undefined })).toEqual(['purchase.discount_missing']);
    expect(gaps({ currency: 'USD' })).toEqual(['purchase.currency_not_egp']);
    expect(gaps({}, { baseUomKg: undefined })).toEqual(['purchase.base_unit_not_mass']);
  });

  it('case 8: confidence follows the evidence: L2 when every line was received in full, L3 when any is short or has no received quantity', () => {
    expect(weightedAveragePurchasePrice(base([loose])).price?.confidence).toBe('L2_supplier_tds');
    expect(weightedAveragePurchasePrice(base([line('L2', { quantity: '100', receivedQuantity: '90' })])).price?.confidence).toBe('L3_standard');
    expect(weightedAveragePurchasePrice(base([line('L2', { quantity: '100', receivedQuantity: undefined })])).price?.confidence).toBe('L3_standard');
  });

  it('case 9: Sanad base quantity that disagrees with the declared factor is a warning; the declared factor is used', () => {
    // 2 drums = 50 kg by the declared factor; Sanad says 40.
    const r = weightedAveragePurchasePrice(base([line('L1', { uom: DRUM, quantity: '2', unitCost: '100', baseQuantity: '40' })]));
    expect(r.price?.value).toBe('4');
    expect(r.warnings).toEqual(['purchase.base_quantity_disagrees:L1']);
  });

  it('case 10: a base unit that is not 1 kg is converted by its declared factor: 4 L-bottles of 0.5 kg each at 10 = 40 / 2 kg = 20 EGP/kg', () => {
    const r = weightedAveragePurchasePrice(base([line('L1', { uom: 'زجاجة', quantity: '4', unitCost: '10' })], { baseUom: 'زجاجة', baseUomKg: '0.5', conversions: {} }));
    expect(r.price?.value).toBe('20');
  });

  it('is exact and deterministic: 8075 / 150 has no float error and the same input hashes the same', () => {
    const lines = [drums, line('L2', { quantity: '100', unitCost: '55.00' })];
    const a = weightedAveragePurchasePrice(base(lines));
    const b = weightedAveragePurchasePrice(base(lines));
    expect(dec(a.price?.value ?? '0').toDecimalPlaces(6).toFixed()).toBe('53.833333');
    expect(a.inputHash).toBe(b.inputHash);
    expect(a.outputHash).toBe(b.outputHash);
  });
});
