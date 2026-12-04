import { describe, expect, it } from 'vitest';
import { checkMaterialData, type QaMaterialInput, type QaProperty } from './check';

// Fictional TEST inputs, chosen so every comparison is exact by hand.
const prop = (id: string, property: string, over: Partial<QaProperty> = {}): QaProperty => ({
  id,
  property,
  value: null,
  min: null,
  max: null,
  unit: 'mgKOH/g',
  sourceId: 'S1',
  confidence: 'L2_supplier_tds',
  validFrom: '2026-01-01',
  ...over,
});
const material = (over: Partial<QaMaterialInput> = {}): QaMaterialInput => ({
  materialId: 'M1',
  name: 'Test oil',
  properties: [],
  composition: { complete: false, components: [] },
  referencePrice: null,
  purchaseLines: [],
  ...over,
});
const off = { unitSlipTolerancePct: null };

describe('SAP against its stored range', () => {
  const range = prop('R1', 'sap_range', { min: '188', max: '198' });

  it('flags a value above the stored range and proposes removing that value', () => {
    // 205 > 198 by hand.
    const report = checkMaterialData([material({ properties: [prop('P1', 'sap', { value: '205' }), range] })], off);
    expect(report.findings).toHaveLength(1);
    expect(report.findings[0]).toMatchObject({ check: 'sap_outside_range', severity: 'error', facts: { value: '205', rangeMin: '188', rangeMax: '198', side: 'above' }, fix: { kind: 'remove_property_value', propertyValueId: 'P1' } });
  });

  it('flags a value below the range and accepts both ends of the range as inside', () => {
    const below = checkMaterialData([material({ properties: [prop('P1', 'sap', { value: '187.9' }), range] })], off);
    expect(below.findings[0]?.facts.side).toBe('below');
    const edges = checkMaterialData([material({ properties: [prop('P1', 'sap', { value: '188' }), prop('P2', 'sap', { value: '198' }), range] })], off);
    expect(edges.findings).toEqual([]);
  });

  it('says "range unknown" (information, no fix) when no range is stored: never a violation', () => {
    const report = checkMaterialData([material({ properties: [prop('P1', 'sap', { value: '999' })] })], off);
    expect(report.findings).toHaveLength(1);
    expect(report.findings[0]).toMatchObject({ check: 'sap_range_unknown', severity: 'info', fix: null });
  });

  it('does not compare across units: the unit mismatch is reported instead', () => {
    const report = checkMaterialData([material({ properties: [prop('P1', 'sap', { value: '0.14', unit: 'gNaOH/g' }), range] })], off);
    expect(report.findings.map((f) => f.check)).toEqual(['sap_unit_mismatch']);
  });

  it('uses the newest stored range', () => {
    const oldRange = prop('R0', 'sap_range', { min: '100', max: '110', validFrom: '2025-01-01' });
    const report = checkMaterialData([material({ properties: [prop('P1', 'sap', { value: '190' }), oldRange, range] })], off);
    expect(report.findings).toEqual([]);
  });
});

describe('percentages outside 0..100', () => {
  it('flags an active matter of 105 % and a negative purity, and accepts 100 and 0', () => {
    const report = checkMaterialData(
      [material({ properties: [prop('A1', 'active_matter', { value: '105', unit: '%w/w' }), prop('A2', 'purity', { value: '-1', unit: '%w/w' }), prop('A3', 'active_matter', { value: '100', unit: '%w/w' }), prop('A4', 'purity', { value: '0', unit: '%w/w' })] })],
      off,
    );
    expect(report.findings.map((f) => [f.check, f.property, f.refs[0]?.id])).toEqual([
      ['percent_out_of_bounds', 'active_matter', 'A1'],
      ['percent_out_of_bounds', 'purity', 'A2'],
    ]);
  });

  it('checks the ends of a range too and ignores non-percent units', () => {
    const report = checkMaterialData([material({ properties: [prop('A1', 'ethanol_strength', { min: '90', max: '101', unit: '%v/v' }), prop('A2', 'viscosity', { value: '5000', unit: 'mPa·s' })] })], off);
    expect(report.findings).toHaveLength(1);
    expect(report.findings[0]?.facts.fields).toBe('max');
  });
});

describe('composition sum', () => {
  const parts = (...pcts: string[]) => pcts.map((pctWW, i) => ({ id: `C${i}`, pctWW }));

  it('flags a sum over 100 (60.5 + 40 = 100.5), with no fix', () => {
    const report = checkMaterialData([material({ composition: { complete: false, components: parts('60.5', '40') } })], off);
    expect(report.findings[0]).toMatchObject({ check: 'composition_over_100', severity: 'error', facts: { sum: '100.5' }, fix: null });
  });

  it('flags a complete composition that adds to 99.9 and proposes marking it incomplete', () => {
    const report = checkMaterialData([material({ composition: { complete: true, components: parts('70', '29.9') } })], off);
    expect(report.findings[0]).toMatchObject({ check: 'composition_complete_not_100', facts: { sum: '99.9' }, fix: { kind: 'mark_composition_incomplete' } });
  });

  it('is silent for an exact 100 and for an incomplete list under 100', () => {
    expect(checkMaterialData([material({ composition: { complete: true, components: parts('33.3', '33.3', '33.4') } })], off).findings).toEqual([]);
    expect(checkMaterialData([material({ composition: { complete: false, components: parts('10') } })], off).findings).toEqual([]);
  });
});

describe('price versus unit conversions', () => {
  const ref = { id: 'PR1', perKg: '50', sourceId: 'S2', confidence: 'L3_standard', quotedOn: '2026-11-01' };

  it('reports purchase lines whose unit has no conversion factor', () => {
    const report = checkMaterialData([material({ purchaseLines: [{ lineId: 'L1', verdict: 'missing', reason: 'purchase.conversion_missing', pricePerKg: null }, { lineId: 'L2', verdict: 'used', reason: null, pricePerKg: '48' }] })], off);
    expect(report.findings.map((f) => f.check)).toEqual(['price_unit_conversion_missing']);
    expect(report.findings[0]?.refs.map((r) => r.id)).toEqual(['L1']);
  });

  it('flags a reference price 1000 times a purchase price (50000 vs 50) when a tolerance is set', () => {
    const slipped = { ...ref, perKg: '50000' };
    const report = checkMaterialData([material({ referencePrice: slipped, purchaseLines: [{ lineId: 'L1', verdict: 'used', reason: null, pricePerKg: '50' }] })], { unitSlipTolerancePct: '5' });
    expect(report.findings[0]).toMatchObject({ check: 'price_unit_slip', fix: { kind: 'remove_price', priceId: 'PR1' } });
  });

  it('flags the other direction (0.05 vs 50) and not a plain 10 % difference', () => {
    const tiny = checkMaterialData([material({ referencePrice: { ...ref, perKg: '0.05' }, purchaseLines: [{ lineId: 'L1', verdict: 'used', reason: null, pricePerKg: '50' }] })], { unitSlipTolerancePct: '5' });
    expect(tiny.findings).toHaveLength(1);
    const normal = checkMaterialData([material({ referencePrice: { ...ref, perKg: '55' }, purchaseLines: [{ lineId: 'L1', verdict: 'used', reason: null, pricePerKg: '50' }] })], { unitSlipTolerancePct: '5' });
    expect(normal.findings).toEqual([]);
  });

  it('skips the slip check, and says so, while no tolerance is set', () => {
    const report = checkMaterialData([material({ referencePrice: { ...ref, perKg: '50000' }, purchaseLines: [{ lineId: 'L1', verdict: 'used', reason: null, pricePerKg: '50' }] })], off);
    expect(report.findings).toEqual([]);
    expect(report.skipped).toEqual([{ check: 'price_unit_slip', reason: 'data_qa.slip_tolerance_unknown' }]);
  });
});

describe('order and fingerprints', () => {
  it('lists errors first and gives the same fingerprint for the same facts, a new one when a value changes', () => {
    const props = [prop('P1', 'sap', { value: '999' }), prop('A1', 'active_matter', { value: '105', unit: '%w/w' })];
    const a = checkMaterialData([material({ properties: props })], off);
    const b = checkMaterialData([material({ properties: [...props].reverse() })], off);
    expect(a.findings.map((f) => f.severity)).toEqual(['error', 'info']);
    expect(b.findings.map((f) => f.fingerprint)).toEqual(a.findings.map((f) => f.fingerprint));
    const changed = checkMaterialData([material({ properties: [props[0] as QaProperty, prop('A1', 'active_matter', { value: '106', unit: '%w/w' })] })], off);
    expect(changed.findings[0]?.fingerprint).not.toBe(a.findings[0]?.fingerprint);
  });
});
