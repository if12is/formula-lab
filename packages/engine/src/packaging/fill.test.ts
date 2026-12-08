import { describe, expect, it } from 'vitest';
import type { SourcedValue } from '../contract';
import { qty } from '../core/quantity';
import { fixture } from '../test-fixtures';
import { leavesOf } from '../trace/trace';
import { actualFill, fillBothWays, fillMassFromVolume, headspaceCheck, volumeFromMass } from './fill';

/*
 * H-06 / H-07. All numbers are TEST INPUTS (sourceId TEST-FIXTURE): the overfill %, headspace %, densities and capacities are not
 * standard values. Hand calculations:
 *   actualFill:  100 mL +3 %  = 100 + 3 = 103 mL ;  500 g +0 % = 500 g (explicit 0 is a value) ;  0.25 L +2.5 % = 0.25 + 0.00625 = 0.25625 L
 *   mass:        103 mL x 1.02 g/mL = 105.06 g ;  250 mL x 0.85 = 212.5 g ;  1 L = 1000 mL x 0.9988 = 998.8 g
 *   volume:      105.06 g / 1.02 = 103 mL ;  450 g / 0.90 = 500 mL ;  1 kg = 1000 g / 1.25 = 800 mL
 *   headspace:   103 mL in 120 mL brimful, 10 % => usable 108, margin +5 PASS ;  103 mL in 110, 10 % => usable 99, margin -4 FAIL ;
 *                103 mL in 103 mL, 0 mL headspace => margin 0 PASS ;  105.06 g at 1.02 => 103 mL
 */
const density = (value: string, confidence: SourcedValue['confidence'] = 'L1_coa_batch'): SourcedValue => ({
  value, unit: 'g/mL', sourceId: 'TEST-FIXTURE', confidence, validFrom: '2026-01-01',
});

describe('actualFill (H-06)', () => {
  it('1) 100 mL nominal + 3 % overfill = 103 mL (overfill 3 mL), traced to the nominal and the overfill %', () => {
    const r = actualFill({ nominal: qty('100', 'mL'), overfillPct: '3' });
    expect(r.ok && [r.value.actual.value, r.value.actual.unit, r.value.overfill.value]).toEqual(['103', 'mL', '3']);
    expect(r.ok && leavesOf(r.value.actual.trace).map((l) => l.label)).toEqual(['Nominal fill (mL)', 'Nominal fill (mL)', 'Overfill (% of nominal)']);
  });

  it('2) an explicit 0 % overfill is a value: 500 g stays 500 g', () => {
    const r = actualFill({ nominal: qty('500', 'g'), overfillPct: '0' });
    expect(r.ok && [r.value.actual.value, r.value.actual.unit]).toEqual(['500', 'g']);
  });

  it('3) 0.25 L + 2.5 % = 0.25625 L, in the nominal unit; a SourcedValue nominal keeps its source in the trace', () => {
    const r = actualFill({ nominal: { value: '0.25', unit: 'L', sourceId: 'TEST-FIXTURE', confidence: 'L2_supplier_tds', validFrom: '2026-01-01' }, overfillPct: '2.5' });
    expect(r.ok && [r.value.actual.value, r.value.actual.unit]).toEqual(['0.25625', 'L']);
    expect(r.ok && leavesOf(r.value.actual.trace).find((l) => l.sourceId === 'TEST-FIXTURE')?.confidence).toBe('L2_supplier_tds');
  });

  it('4) a missing overfill % is a gap (never 0); a negative or non-numeric one and a bad nominal are gaps', () => {
    const gap = (r: ReturnType<typeof actualFill>) => (r.ok ? [] : r.missing.map((m) => [m.property, m.reason]));
    expect(gap(actualFill({ nominal: qty('100', 'mL'), overfillPct: undefined }))).toEqual([['overfillPct', 'input.missing']]);
    expect(gap(actualFill({ nominal: qty('100', 'mL'), overfillPct: '-1' }))).toEqual([['overfillPct', 'input.out_of_range']]);
    expect(gap(actualFill({ nominal: qty('100', 'mL'), overfillPct: 'abc' }))).toEqual([['overfillPct', 'input.invalid_number']]);
    expect(gap(actualFill({ nominal: qty('0', 'mL'), overfillPct: '3' }))).toEqual([['nominal', 'fill.nominal_must_be_positive_mass_or_volume']]);
    expect(gap(actualFill({ nominal: qty('5', 'EGP'), overfillPct: '3' }))).toEqual([['nominal', 'fill.nominal_must_be_positive_mass_or_volume']]);
  });
});

describe('fillMassFromVolume / volumeFromMass (H-06)', () => {
  it('1) 103 mL x 1.02 g/mL = 105.06 g, with the density source in the trace', () => {
    const r = fillMassFromVolume(qty('103', 'mL'), density('1.02'), {});
    expect(r.ok && [r.value.value, r.value.unit]).toEqual(['105.06', 'g']);
    expect(r.ok && leavesOf(r.value.trace).find((l) => l.label.startsWith('Measured product density'))).toMatchObject({ sourceId: 'TEST-FIXTURE', confidence: 'L1_coa_batch' });
  });

  it('2) litres and kg/L convert: 1 L x 0.9988 = 998.8 g ; 250 mL x 0.85 = 212.5 g', () => {
    expect(fillMassFromVolume(qty('1', 'L'), density('0.9988'), {})).toMatchObject({ ok: true, value: { value: '998.8' } });
    expect(fillMassFromVolume(qty('250', 'mL'), { ...density('0.85'), unit: 'kg/L' }, {})).toMatchObject({ ok: true, value: { value: '212.5' } });
  });

  it('3) mass to volume: 105.06 g / 1.02 = 103 mL ; 450 g / 0.90 = 500 mL ; 1 kg / 1.25 = 800 mL', () => {
    expect(volumeFromMass(qty('105.06', 'g'), density('1.02'), {})).toMatchObject({ ok: true, value: { value: '103', unit: 'mL' } });
    expect(volumeFromMass(qty('450', 'g'), density('0.90'), {})).toMatchObject({ ok: true, value: { value: '500' } });
    expect(volumeFromMass(qty('1', 'kg'), density('1.25'), {})).toMatchObject({ ok: true, value: { value: '800' } });
  });

  it('4) no density is a gap (never 1.0 g/mL); L7 and a zero density are refused; a wrong dimension is a gap', () => {
    const gap = (r: { ok: boolean; missing?: { property: string; reason: string }[] }) => (r.ok ? [] : (r.missing ?? []).map((m) => [m.property, m.reason]));
    expect(gap(fillMassFromVolume(qty('100', 'mL'), undefined, {}))).toEqual([['productDensity', 'density.required_for_conversion']]);
    expect(gap(volumeFromMass(qty('100', 'g'), undefined, {}))).toEqual([['productDensity', 'density.required_for_conversion']]);
    expect(gap(volumeFromMass(qty('100', 'g'), density('0'), {}))).toEqual([['productDensity', 'density.must_be_positive_density_unit']]);
    expect(gap(fillMassFromVolume(qty('100', 'mL'), density('1', 'L7_estimate'), {}))).toEqual([['productDensity', 'confidence.l7_requires_signed_override']]);
    expect(gap(fillMassFromVolume(qty('100', 'g'), density('1'), {}))).toEqual([['volume', 'fill.volume_required']]);
    expect(gap(volumeFromMass(qty('100', 'mL'), density('1'), {}))).toEqual([['mass', 'fill.mass_required']]);
  });

  it('5) fillBothWays gives mL and g from either side: 103 mL -> 105.06 g ; 105.06 g -> 103 mL', () => {
    const a = fillBothWays(qty('103', 'mL'), density('1.02'), {});
    const b = fillBothWays(qty('105.06', 'g'), density('1.02'), {});
    expect(a.ok && [a.value.mL.value, a.value.g.value]).toEqual(['103', '105.06']);
    expect(b.ok && [b.value.mL.value, b.value.g.value]).toEqual(['103', '105.06']);
    expect(fillBothWays(qty('103', 'mL'), undefined, {}).ok).toBe(false);
  });
});

describe('headspaceCheck on the actual fill (H-07)', () => {
  const base = { containerId: 'BOTTLE-100', fill: qty('103', 'mL'), brimfulMl: fixture('120', 'mL', 'L2_supplier_tds'), headspace: { kind: 'pct', value: '10' } as const, policy: {} };
  const v = (t: { value: string } | undefined) => t?.value;

  it('1) 103 mL in 120 mL brimful with 10 % headspace: usable 108, margin +5 => PASS', () => {
    const r = headspaceCheck(base);
    expect([r.status, v(r.headspaceMl), v(r.usableMl), v(r.marginMl)]).toEqual(['PASS', '12', '108', '5']);
  });

  it('2) 103 mL in 110 mL, 10 %: usable 99, margin -4 => FAIL (the overfill is what does not fit)', () => {
    const r = headspaceCheck({ ...base, brimfulMl: fixture('110', 'mL') });
    expect([r.status, v(r.usableMl), v(r.marginMl)]).toEqual(['FAIL', '99', '-4']);
  });

  it('3) exactly full with 0 mL headspace passes (<=); the mass fill goes through the density: 105.06 g / 1.02 = 103 mL', () => {
    expect(headspaceCheck({ ...base, brimfulMl: fixture('103', 'mL'), headspace: { kind: 'mL', value: '0' } }).status).toBe('PASS');
    const r = headspaceCheck({ ...base, fill: qty('105.06', 'g'), productDensity: density('1.02') });
    expect([r.status, v(r.nominalMl), v(r.marginMl)]).toEqual(['PASS', '103', '5']);
  });

  it('4) a missing capacity, headspace or density is UNKNOWN with the gaps, never PASS', () => {
    const gaps = (r: ReturnType<typeof headspaceCheck>) => r.missing.map((m) => m.property);
    expect(headspaceCheck({ ...base, brimfulMl: undefined }).status).toBe('UNKNOWN');
    expect(gaps(headspaceCheck({ ...base, brimfulMl: undefined, headspace: undefined }))).toEqual(['brimfulMl', 'headspace']);
    expect(gaps(headspaceCheck({ ...base, fill: qty('105.06', 'g') }))).toEqual(['productDensity']);
  });
});
