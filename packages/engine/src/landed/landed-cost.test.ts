import { describe, expect, it } from 'vitest';
import type { SourcedValue } from '../contract';
import type { FxRate } from '../core/fx';
import type { Unit } from '../core/quantity';
import type { TaxRegime } from '../pricing/tax';
import { buildLandedCost, type ShipmentChargeInput, type ShipmentInput, type ShipmentLineInput } from './landed-cost';

// Fictional TEST inputs, chosen so every figure is exact by hand.
const sv = (value: string, unit: Unit, confidence: SourcedValue['confidence'] = 'L2_supplier_tds'): SourcedValue => ({ value, unit, sourceId: 'INV-1', confidence, validFrom: '2026-03-10' });
const usd: FxRate = { from: 'USD', to: 'EGP', rate: '50', date: '2026-03-10', sourceId: 'FX-1', source: 'TEST', confidence: 'L3_standard' };
const line = (id: string, kg: string, price: string, over: Partial<ShipmentLineInput> = {}): ShipmentLineInput => ({ lineId: `l-${id}`, materialId: id, quantity: sv(kg, 'kg'), unitPrice: sv(price, 'USD'), ...over });
const charge = (id: string, type: ShipmentChargeInput['type'], basis: ShipmentChargeInput['basis'], amount: string, unit: Unit, vatBase = false): ShipmentChargeInput => ({ chargeId: id, type, basis, amount: sv(amount, unit), vatBase });
const regime: TaxRegime = { productFamilyId: 'shipment', taxType: 'vat', ratePct: '14', validFrom: '2026-01-01', sourceId: 'R-1', confidence: 'L6_community' };
const vat = (over: Partial<NonNullable<ShipmentInput['vat']>> = {}): NonNullable<ShipmentInput['vat']> => ({ setting: { mode: 'rate', ratePct: '14' }, regimes: [regime], productFamilyId: 'shipment', taxType: 'vat', ...over });

// A: 1000 kg x 2 USD = 2000 USD, B: 500 kg x 4 USD = 2000 USD, C: 500 kg x 6 USD = 3000 USD. Rate 50: 100 000 / 100 000 / 150 000 EGP.
const base = (over: Partial<ShipmentInput> = {}): ShipmentInput => ({
  shipmentDate: '2026-03-10',
  currency: 'USD',
  lines: [line('A', '1000', '2'), line('B', '500', '4'), line('C', '500', '6')],
  charges: [charge('freight', 'freight', 'weight', '4000', 'EGP'), charge('duty', 'duty', 'value', '700', 'USD', true)],
  fxRates: [usd],
  vat: vat({ setting: { mode: 'disabled' } }),
  ...over,
});

const perKg = (r: ReturnType<typeof buildLandedCost>): string[] => r.lines.map((l) => l.deliveredUnitCostPerKg?.value ?? 'null');
const reasons = (r: ReturnType<typeof buildLandedCost>): string[] => r.missing.map((m) => `${m.materialId ?? ''}|${m.property}|${m.reason}`);

describe('G-07 landed cost of a shipment', () => {
  it('case 1: 3 lines, freight 4000 EGP by weight + duty 700 USD by value, invoice in USD at 50, VAT off => 112 / 222 / 332 EGP per kg', () => {
    const r = buildLandedCost(base());
    expect(r.ok).toBe(true);
    // freight by weight (1000 : 500 : 500 kg): 2000 / 1000 / 1000. duty by value (2000 : 2000 : 3000 USD): 200 / 200 / 300 USD = 10 000 / 10 000 / 15 000 EGP.
    expect(r.lines.map((l) => l.shares.map((s) => s.amountEgp))).toEqual([['2000', '10000'], ['1000', '10000'], ['1000', '15000']]);
    expect(r.lines.map((l) => l.shares.map((s) => s.amount))).toEqual([['2000.00', '200.00'], ['1000.00', '200.00'], ['1000.00', '300.00']]);
    // A: 100 000 + 2000 + 10 000 = 112 000 / 1000 kg; B: 111 000 / 500; C: 166 000 / 500.
    expect(perKg(r)).toEqual(['112', '222', '332']);
    expect(r.totals).toEqual({ invoiceValueEgp: '350000', chargesEgp: '39000', vatEgp: '0', deliveredValueEgp: '389000' });
    expect(r.charges.map((c) => [c.chargeId, c.amount, c.amountEgp, c.currency])).toEqual([['freight', '4000', '4000', 'EGP'], ['duty', '700', '35000', 'USD']]);
    // every unit cost has a trace that reaches the dated rate and the charge leaves
    const traceText = JSON.stringify(r.lines[0]?.deliveredUnitCostPerKg?.trace);
    expect(traceText).toContain('FX-1');
    expect(traceText).toContain('freight share');
    expect(r.lines[0]?.confidence).toBe('L3_standard');
  });

  it('case 2: input VAT 14 % on the goods and on the duty (not on freight), NOT recoverable => added: A (100 000 + 10 000) x 14 % = 15 400 => 127.4 EGP per kg', () => {
    const r = buildLandedCost(base({ vat: vat({ recoverable: false }) }));
    expect(r.ok).toBe(true);
    expect(r.lines.map((l) => l.vatEgp)).toEqual(['15400', '15400', '23100']);
    // A: 112 000 + 15 400 = 127 400 / 1000 = 127.4; B: 111 000 + 15 400 = 126 400 / 500 = 252.8; C: 166 000 + 23 100 = 189 100 / 500 = 378.2
    expect(perKg(r)).toEqual(['127.4', '252.8', '378.2']);
    expect(r.lines[0]?.exVatUnitCostPerKg?.value).toBe('112');
    expect(r.totals?.vatEgp).toBe('53900');
    expect(r.warnings).toContain('tax.input_vat_added_to_cost');
  });

  it('case 3: the same VAT RECOVERABLE stays out of the cost (127.4 becomes 112) but is still reported; a regime still pending is flagged', () => {
    const r = buildLandedCost(base({ vat: vat({ recoverable: true, regimeVerification: 'pending' }) }));
    expect(r.ok).toBe(true);
    expect(perKg(r)).toEqual(['112', '222', '332']);
    expect(r.lines[0]?.vatEgp).toBe('15400');
    expect(r.vat).toEqual({ state: 'applied', ratePct: '14', recoverable: true, regimeVerification: 'pending' });
    expect(r.warnings).toContain('tax.input_vat_regime_pending');
    expect(r.warnings).not.toContain('tax.input_vat_added_to_cost');
  });

  it('case 3b: a self_reviewed regime (owner decision, no accountant) is still flagged, only a verified one is not', () => {
    const flagged = buildLandedCost(base({ vat: vat({ recoverable: true, regimeVerification: 'self_reviewed' }) }));
    expect(flagged.warnings).toContain('tax.input_vat_regime_pending');
    expect(flagged.vat?.regimeVerification).toBe('self_reviewed');
    const signed = buildLandedCost(base({ vat: vat({ recoverable: true, regimeVerification: 'verified' }) }));
    expect(signed.warnings).not.toContain('tax.input_vat_regime_pending');
  });

  it('case 4: VAT at a rate above zero with recoverability undecided, no VAT setting, or no regime in force on the shipment date is a gap, never an assumption', () => {
    const undecided = buildLandedCost(base({ vat: vat() }));
    expect(undecided.ok).toBe(false);
    expect(undecided.lines.every((l) => l.deliveredUnitCostPerKg === null)).toBe(true);
    expect(reasons(undecided)).toEqual(['|inputVat:recoverable|tax.input_vat_recoverability_missing']);
    expect(reasons(buildLandedCost(base({ vat: undefined })))).toEqual(['|tax:shipment:vat|tax.setting_missing']);
    expect(reasons(buildLandedCost(base({ vat: vat({ recoverable: false }), shipmentDate: '2025-12-31', fxRates: [{ ...usd, date: '2025-12-31' }] })))).toEqual(['|tax:shipment:vat|tax.regime_missing']);
    // 0 % needs no recoverability decision and adds nothing
    const zero = buildLandedCost(base({ vat: vat({ setting: { mode: 'rate', ratePct: '0' }, regimes: [{ ...regime, ratePct: '0' }] }) }));
    expect(zero.ok).toBe(true);
    expect(perKg(zero)).toEqual(['112', '222', '332']);
  });

  it('case 5: rounding remainder: 100.00 EGP of clearance over three equal lines is 33.34 + 33.33 + 33.33 and adds up to exactly 100', () => {
    const r = buildLandedCost({
      shipmentDate: '2026-03-10',
      currency: 'EGP',
      lines: ['A', 'B', 'C'].map((id) => ({ lineId: `l-${id}`, materialId: id, quantity: sv('10', 'kg'), unitPrice: sv('30', 'EGP') })),
      charges: [charge('c', 'clearance', 'value', '100.00', 'EGP')],
      vat: vat({ setting: { mode: 'disabled' } }),
    });
    expect(r.ok).toBe(true);
    expect(r.lines.map((l) => l.shares[0]?.amount)).toEqual(['33.34', '33.33', '33.33']);
    expect(r.charges[0]?.shares.map((s) => s.amount)).toEqual(['33.34', '33.33', '33.33']);
    // (300 + 33.34) / 10 = 33.334 ; the unit cost is exact, not rounded
    expect(perKg(r)).toEqual(['33.334', '33.333', '33.333']);
    expect(r.totals?.chargesEgp).toBe('100');
  });

  it('case 6: a missing dated rate is a gap (fx:USD->EGP), never 1 and never zero: no unit cost, but the quantities stay', () => {
    const r = buildLandedCost(base({ fxRates: [] }));
    expect(r.ok).toBe(false);
    expect(reasons(r)).toContain('|fx:USD->EGP|cost.fx_rate_required');
    expect(r.lines.every((l) => l.deliveredUnitCostPerKg === null && l.deliveredValueEgp === null)).toBe(true);
    expect(r.lines.map((l) => l.quantityKg)).toEqual(['1000', '500', '500']);
    expect(r.totals).toBeNull();
  });

  it('case 7: a rate dated AFTER the shipment is refused; a rate from an earlier day is used and flagged', () => {
    const after = buildLandedCost(base({ fxRates: [{ ...usd, date: '2026-03-11' }] }));
    expect(reasons(after)).toContain('|fx:USD->EGP|landed.fx_rate_after_shipment');
    const earlier = buildLandedCost(base({ fxRates: [{ ...usd, date: '2026-03-08' }] }));
    expect(earlier.ok).toBe(true);
    expect(earlier.warnings).toContain('landed.fx_rate_not_on_shipment_date:USD:2026-03-08');
    // a rate chosen for another day (forDate) does not apply
    expect(reasons(buildLandedCost(base({ fxRates: [{ ...usd, forDate: '2026-03-09' }] })))).toContain('|fx:USD->EGP|cost.fx_rate_required');
  });

  it('case 8: duty from the lines\' own rates: A 5 % of 100 000 = 5000, B 10 % of 100 000 = 10 000; a line without a rate is a gap (no invented rate)', () => {
    const lines = [line('A', '1000', '2', { dutyRatePct: sv('5', '%') }), line('B', '500', '4', { dutyRatePct: sv('10', '%') })];
    const withRates = buildLandedCost(base({ lines, charges: [{ chargeId: 'd', type: 'duty', basis: 'value', mode: 'line_rates', vatBase: true }] }));
    expect(withRates.ok).toBe(true);
    expect(withRates.lines.map((l) => l.chargesEgp)).toEqual(['5000', '10000']);
    // A: (100 000 + 5000) / 1000 = 105 ; B: (100 000 + 10 000) / 500 = 220
    expect(perKg(withRates)).toEqual(['105', '220']);
    expect(withRates.warnings).toContain('landed.duty_base_invoice_value');

    const noRate = buildLandedCost(base({ lines: [lines[0] as ShipmentLineInput, line('C', '500', '6')], charges: [{ chargeId: 'd', type: 'duty', basis: 'value', mode: 'line_rates', vatBase: true }] }));
    expect(noRate.ok).toBe(false);
    expect(reasons(noRate)).toEqual(['C|dutyRatePct|landed.duty_rate_missing']);
    // line_rates is for a duty only
    expect(reasons(buildLandedCost(base({ charges: [{ chargeId: 'f', type: 'freight', basis: 'weight', mode: 'line_rates', vatBase: false }] })))).toEqual(['|charge:f|landed.line_rates_only_duty']);
  });

  it('case 9: volume and quantity bases need their figure on every line (gaps list each line); with it the split is exact', () => {
    const byVolume = base({ charges: [charge('f', 'freight', 'volume', '90.00', 'EGP')] });
    expect(reasons(buildLandedCost(byVolume))).toEqual(['A|volume|landed.volume_missing', 'B|volume|landed.volume_missing', 'C|volume|landed.volume_missing']);
    const lines = [line('A', '1000', '2', { volume: sv('1', 'L') }), line('B', '500', '4', { volume: sv('500', 'mL') }), line('C', '500', '6', { volume: sv('1.5', 'L') })];
    const r = buildLandedCost({ ...byVolume, lines });
    // 90.00 over 1 : 0.5 : 1.5 litres = 30 / 15 / 45
    expect(r.ok).toBe(true);
    expect(r.lines.map((l) => l.shares[0]?.amount)).toEqual(['30.00', '15.00', '45.00']);
    const byPackages = buildLandedCost({ ...base({ charges: [charge('p', 'port', 'quantity', '10.00', 'EGP')] }), lines: [line('A', '1000', '2', { packages: sv('5', 'pc') }), line('B', '500', '4', { packages: sv('2', 'pc') }), line('C', '500', '6', { packages: sv('3', 'pc') })] });
    expect(byPackages.lines.map((l) => l.shares[0]?.amount)).toEqual(['5.00', '2.00', '3.00']);
  });

  it('case 10: every gap of every line and charge is returned together, nothing is counted as zero', () => {
    const r = buildLandedCost(
      base({
        lines: [{ ...line('A', '1000', '2'), unitPrice: sv('2', 'EGP') }, line('B', '5', '4', { quantity: sv('5', 'L') }), line('C', '500', '6')],
        charges: [{ chargeId: 'x', type: 'insurance', basis: 'value', vatBase: true }, charge('y', 'freight', 'weight', '10.005', 'EGP')],
      }),
    );
    expect(r.ok).toBe(false);
    expect(reasons(r)).toEqual(expect.arrayContaining(['A|unitPrice|input.unit_mismatch', 'B|quantity|landed.quantity_not_mass', '|charge:x|landed.charge_amount_missing']));
    expect(r.lines.every((l) => l.deliveredUnitCostPerKg === null)).toBe(true);
  });

  it('case 11: the confidence of a delivered cost is that of its weakest figure; L7 inputs need a signed override', () => {
    const weak = buildLandedCost(base({ charges: [{ ...charge('freight', 'freight', 'weight', '4000', 'EGP'), amount: sv('4000', 'EGP', 'L6_community') }, charge('duty', 'duty', 'value', '700', 'USD', true)] }));
    expect(weak.lines.map((l) => l.confidence)).toEqual(['L6_community', 'L6_community', 'L6_community']);
    const estimate = buildLandedCost(base({ charges: [{ ...charge('freight', 'freight', 'weight', '4000', 'EGP'), amount: sv('4000', 'EGP', 'L7_estimate') }] }));
    expect(estimate.ok).toBe(false);
    expect(reasons(estimate)).toContain('|charge:freight|confidence.l7_requires_signed_override');
  });

  it('case 12: deterministic: the same shipment gives the same hashes, and a changed figure changes them; no lines or a bad date are gaps', () => {
    const a = buildLandedCost(base());
    const b = buildLandedCost(base());
    expect(a.outputHash).toBe(b.outputHash);
    expect(a.inputHash).toBe(b.inputHash);
    expect(buildLandedCost(base({ charges: [charge('freight', 'freight', 'weight', '4001', 'EGP')] })).outputHash).not.toBe(a.outputHash);
    expect(reasons(buildLandedCost(base({ lines: [] })))).toEqual(['|lines|landed.no_lines']);
    expect(reasons(buildLandedCost(base({ shipmentDate: '10/03/2026' })))).toEqual(['|shipmentDate|landed.shipment_date_invalid']);
    expect(buildLandedCost(base({ charges: [] })).warnings).toContain('landed.no_charges');
  });
});
