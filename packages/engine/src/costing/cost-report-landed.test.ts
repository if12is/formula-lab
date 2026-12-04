import { describe, expect, it } from 'vitest';
import type { SourcedValue } from '../contract';
import type { Candidate } from '../data/resolve';
import type { FxRate } from '../core/fx';
import type { Unit } from '../core/quantity';
import { buildLandedCost, type ShipmentChargeInput, type ShipmentInput, type ShipmentLineInput } from '../landed/landed-cost';
import { buildCostReport } from './cost-report';

// F-13: costing a formula with the DELIVERED cost of a shipment instead of the supplier's invoice price. The app does exactly this shaping
// (App\Services\Landed\DeliveredCostService): each complete shipment line becomes one EGP-per-kg candidate dated on its shipment, and the
// cost report picks among candidates like among any quotes. Fictional TEST inputs, every figure exact by hand.
const sv = (value: string, unit: Unit): SourcedValue => ({ value, unit, sourceId: 'INV-1', confidence: 'L2_supplier_tds', validFrom: '2026-03-10' });
const usd: FxRate = { from: 'USD', to: 'EGP', rate: '50', date: '2026-03-10', sourceId: 'FX-1', source: 'TEST', confidence: 'L3_standard' };
const line = (id: string, kg: string, price: string): ShipmentLineInput => ({ lineId: `l-${id}`, materialId: id, quantity: sv(kg, 'kg'), unitPrice: sv(price, 'USD') });
const charge = (id: string, type: ShipmentChargeInput['type'], basis: ShipmentChargeInput['basis'], amount: string, unit: Unit): ShipmentChargeInput => ({ chargeId: id, type, basis, amount: sv(amount, unit), vatBase: false });

// A: 1000 kg x 2 USD, B: 500 kg x 4 USD, C: 500 kg x 6 USD at 50 => invoice 100 / 200 / 300 EGP per kg. Freight 4000 EGP by weight + duty 700 USD by value
// => delivered 112 / 222 / 332 EGP per kg (the same shipment as the landed-cost case 1).
const shipment = (over: Partial<ShipmentInput> = {}): ShipmentInput => ({
  shipmentDate: '2026-03-10',
  currency: 'USD',
  lines: [line('A', '1000', '2'), line('B', '500', '4'), line('C', '500', '6')],
  charges: [charge('freight', 'freight', 'weight', '4000', 'EGP'), charge('duty', 'duty', 'value', '700', 'USD')],
  fxRates: [usd],
  vat: { setting: { mode: 'disabled' }, regimes: [], productFamilyId: 'shipment', taxType: 'vat' },
  ...over,
});

/** The candidates the app builds from a landed-cost report: one per line with a complete delivered cost, nothing for a gap. */
const delivered = (r: ReturnType<typeof buildLandedCost>, shipmentDate: string): Record<string, Candidate[]> => {
  const out: Record<string, Candidate[]> = {};
  for (const l of r.lines) {
    out[l.materialId] = l.deliveredUnitCostPerKg === null ? [] : [{ value: l.deliveredUnitCostPerKg.value, unit: 'EGP', sourceId: `ship-${l.lineId}`, confidence: l.confidence ?? 'L2_supplier_tds', validFrom: shipmentDate }];
  }
  return out;
};

const formula = [{ materialId: 'A', percentWW: '50' }, { materialId: 'B', percentWW: '30' }, { materialId: 'C', percentWW: '20' }];
const invoiceQuote = (value: string): Candidate => ({ value, unit: 'EGP', sourceId: 'QUOTE', confidence: 'L2_supplier_tds', validFrom: '2026-03-01' });

describe('F-13 cost report costed with the landed (delivered) cost', () => {
  it('case 1: 50 % A + 30 % B + 20 % C at the delivered 112 / 222 / 332 => 56 + 66.6 + 66.4 = 189 EGP/kg (the invoice-price basis gives 50 + 60 + 60 = 170)', () => {
    const landed = buildLandedCost(shipment());
    expect(landed.ok).toBe(true);
    const onDelivered = buildCostReport({ datasetVersion: 'test', lines: formula, quotes: delivered(landed, '2026-03-10') });
    expect(onDelivered.ok).toBe(true);
    expect(onDelivered.lines.map((l) => [l.materialId, l.priceEgpPerKg, l.contributionEgpPerKg])).toEqual([['A', '112', '56'], ['B', '222', '66.6'], ['C', '332', '66.4']]);
    expect(onDelivered.total?.value).toBe('189');
    // The same formula on the raw invoice prices: strictly cheaper, the difference being exactly the landed charges (19 EGP/kg here).
    const onInvoice = buildCostReport({ datasetVersion: 'test', lines: formula, quotes: { A: [invoiceQuote('100')], B: [invoiceQuote('200')], C: [invoiceQuote('300')] } });
    expect(onInvoice.total?.value).toBe('170');
  });

  it('case 2: a shipment with a gap (no dated rate for its USD invoice) gives NO candidate: the line is a gap, never zero and never the invoice price', () => {
    const landed = buildLandedCost(shipment({ fxRates: [] }));
    expect(landed.ok).toBe(false);
    const quotes = delivered(landed, '2026-03-10');
    expect(Object.values(quotes).every((candidates) => candidates.length === 0)).toBe(true);
    const r = buildCostReport({ datasetVersion: 'test', lines: formula, quotes });
    expect(r.ok).toBe(false);
    expect(r.total).toBeNull();
    expect(r.missing.map((m) => [m.materialId, m.property]).sort()).toEqual([['A', 'price'], ['B', 'price'], ['C', 'price']]);
    expect(r.lines.every((l) => l.priceEgpPerKg === null && l.contributionEgpPerKg === null)).toBe(true);
  });

  it('case 3: only the materials that have a complete shipment are priced; the one without keeps a named gap and there is no total and no contributions (A keeps its delivered 112)', () => {
    const landed = buildLandedCost(shipment());
    // B is on no complete shipment: the app offers it no candidate at all.
    const r = buildCostReport({ datasetVersion: 'test', lines: [{ materialId: 'A', percentWW: '50' }, { materialId: 'B', percentWW: '50' }], quotes: { A: delivered(landed, '2026-03-10').A ?? [], B: [] } });
    expect(r.ok).toBe(false);
    expect(r.total).toBeNull();
    expect(r.lines[0]).toMatchObject({ priceEgpPerKg: '112', contributionEgpPerKg: null });
    expect(r.lines[1]).toMatchObject({ priceEgpPerKg: null, quoteIndex: null });
    expect(r.missing.map((m) => [m.materialId, m.property])).toContainEqual(['B', 'price']);
  });

  it('case 4: two complete shipments of one material at the same confidence: the newer shipment prices it (older 112 on 2026-03-10, newer 157 on 2026-04-10 => 100 % = 157)', () => {
    const older = buildLandedCost(shipment());
    const newer = buildLandedCost(shipment({ shipmentDate: '2026-04-10', charges: [charge('freight', 'freight', 'weight', '4000', 'EGP'), charge('duty', 'duty', 'value', '700', 'USD')], lines: [line('A', '1000', '2.36')] }));
    // newer A: 1000 kg x 2.36 USD x 50 = 118 000 EGP; freight 4000 (all on A); duty 700 USD = 35 000 EGP (all on A) => 157 000 / 1000 = 157.
    expect(newer.lines[0]?.deliveredUnitCostPerKg?.value).toBe('157');
    const a = [...(delivered(older, '2026-03-10').A ?? []), ...(delivered(newer, '2026-04-10').A ?? [])];
    const r = buildCostReport({ datasetVersion: 'test', lines: [{ materialId: 'A', percentWW: '100' }], quotes: { A: a } });
    expect(r.ok).toBe(true);
    expect(r.lines[0]?.priceEgpPerKg).toBe('157');
    expect(r.total?.value).toBe('157');
  });
});
