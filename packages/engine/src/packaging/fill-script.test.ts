import { spawnSync } from 'node:child_process';
import { describe, expect, it } from 'vitest';

// H-06/H-07: the script the BOM editor's fill card runs (scripts/packaging-fill.ts), through its real stdin/stdout contract.
// TEST-FIXTURE numbers: the overfill, headspace, density and capacity are not standard values.
const run = (input: unknown) =>
  spawnSync('node', ['--experimental-transform-types', '--no-warnings', '--import', './scripts/node-ts/register.mjs', 'scripts/packaging-fill.ts'], {
    cwd: new URL('../..', import.meta.url),
    input: typeof input === 'string' ? input : JSON.stringify(input),
    encoding: 'utf8',
  });
const sourced = (value: string, unit: string, confidence = 'L1_coa_batch') => ({ value, unit, sourceId: 'src-1', confidence, validFrom: '2026-11-01' });
const full = {
  nominal: { value: '100', unit: 'mL' },
  overfillPct: '3',
  productDensity: sourced('1.02', 'g/mL'),
  brimfulMl: sourced('120', 'mL', 'L2_supplier_tds'),
  headspace: { kind: 'pct', value: '10' },
};

describe('H-06 packaging-fill script', () => {
  it('100 mL + 3 % = 103 mL = 105.06 g at 1.02 g/mL; fits 120 mL brimful with 10 % headspace (margin +5)', () => {
    const r = run(full);
    expect(r.status).toBe(0);
    const out = JSON.parse(r.stdout);
    expect([out.actual.value.actual.value, out.both.value.mL.value, out.both.value.g.value, out.check.status, out.check.marginMl.value]).toEqual(['103', '103', '105.06', 'PASS', '5']);
  });

  it('no overfill % typed: the actual fill is a gap and nothing else is guessed', () => {
    const out = JSON.parse(run({ ...full, overfillPct: undefined }).stdout);
    expect([out.actual.ok, out.actual.missing[0].property, out.both, out.check]).toEqual([false, 'overfillPct', null, null]);
  });

  it('no density or capacity: conversion gap and UNKNOWN check, never a zero or 1.0 g/mL', () => {
    const out = JSON.parse(run({ ...full, productDensity: undefined, brimfulMl: undefined }).stdout);
    expect([out.both.ok, out.both.missing[0].property, out.check.status, out.check.missing.map((m: { property: string }) => m.property)]).toEqual([false, 'productDensity', 'UNKNOWN', ['brimfulMl']]);
  });

  it('exits non-zero on input that is not JSON or has no nominal', () => {
    expect(run('nope').status).toBe(2);
    expect(run({ overfillPct: '3' }).status).toBe(2);
  });
});
