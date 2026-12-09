import { readFileSync } from 'node:fs';
import { canonicalJson, sha256Hex } from '@fl/engine';
import { beforeEach, describe, expect, it } from 'vitest';
import { LocalApi } from '../src/api/local-api';
import { openDatabase, type Db } from '../src/db/database';
import { toWire } from '../src/db/mirror';
import { normalizeDecimal } from '../src/offline/decimal';
import { offlineCostReport } from '../src/offline/cost';
import { addDraftVersion, addPrice, createFormula, formulaDetail, listFormulas, OfflineError, replaceDraftLines } from '../src/offline/formulas';
import { versionHash } from '../src/offline/version-hash';
import { applyPull } from '../src/sync/pull';
import { pendingEntries } from '../src/sync/outbox';
import { recordVersion } from '../src/sync/version';
import { costingRows, ID, price, rate, snapshotOf, testClock, type Rows } from './support/fixture';

interface Vectors {
  recordVersion: { table: string; row: Record<string, string | number | boolean | null>; canonical: string; sha256: string }[];
  versionHash: { lines: Parameters<typeof versionHash>[0]; canonical: string; sha256: string }[];
}
const vectors = JSON.parse(readFileSync(new URL('./fixtures/record-version.json', import.meta.url), 'utf8')) as Vectors;

function dbWith(rows: Rows): Db {
  const db = openDatabase(':memory:');
  applyPull(db, snapshotOf(rows), '2026-12-02T09:00:00Z');
  return db;
}

describe('golden vectors shared with PHP', () => {
  it.each(vectors.recordVersion)('recordVersion of $table equals the SHA-256 of its literal canonical JSON', (v) => {
    expect(recordVersion(v.row)).toBe(v.sha256);
    expect(sha256Hex(v.canonical)).toBe(v.sha256);
  });
  it.each(vectors.versionHash)('versionHash equals the SHA-256 of the literal canonical lines', (v) => {
    expect(versionHash(v.lines)).toBe(v.sha256);
    expect(sha256Hex(v.canonical)).toBe(v.sha256);
  });
  it('the engine canonicalJson is what the vectors assume (sorted keys, no spaces)', () => {
    expect(canonicalJson({ b: '1', a: null })).toBe('{"a":null,"b":"1"}');
  });
});

describe('normalizeDecimal (twin of DecimalNormalizer)', () => {
  it.each([['12.5000', '12.5'], ['007.0', '7'], ['0.0', '0'], ['-0.00', '0'], ['-1.50', '-1.5'], ['100', '100']])('%s -> %s', (a, b) => {
    expect(normalizeDecimal(a)).toBe(b);
  });
  it('refuses non-plain text', () => {
    expect(() => normalizeDecimal('1e3')).toThrow();
    expect(() => normalizeDecimal('')).toThrow();
  });
});

describe('S-09 offline cost report from SQLite (engine buildCostReport)', () => {
  it('hand case: 50 % x 20 EGP + 30 % x (1.5 USD x 40) + 20 % x 0.5 EGP = 10 + 18 + 0.1 = 28.1 EGP/kg', () => {
    const { report, materialNames } = offlineCostReport(dbWith(costingRows()), ID.V1);
    expect(report.ok).toBe(true);
    expect(report.total?.value).toBe('28.1');
    expect(report.lines.map((l) => l.contributionEgpPerKg)).toEqual(['10', '18', '0.1']);
    expect(report.lines.map((l) => l.priceEgpPerKg)).toEqual(['20', '60', '0.5']);
    expect(report.datasetVersion).toBe('determinism-v1');
    expect(materialNames[ID.B]).toBe('Material B');
  });

  it('the same data gives the same outputHash on every run (no clock, no randomness)', () => {
    const a = offlineCostReport(dbWith(costingRows()), ID.V1).report.outputHash;
    const b = offlineCostReport(dbWith(costingRows()), ID.V1).report.outputHash;
    expect(a).toMatch(/^[0-9a-f]{64}$/);
    expect(a).toBe(b);
  });

  it('no exchange rate for the USD price: the cost stops with missing[] (fx:USD->EGP), never a zero', () => {
    const rows = costingRows();
    rows.exchange_rates = [];
    const { report } = offlineCostReport(dbWith(rows), ID.V1);
    expect(report.ok).toBe(false);
    expect(report.total).toBeNull();
    expect(report.missing.some((m) => m.property.includes('fx:USD'))).toBe(true);
  });

  it('a rate dated AFTER the quote day is not used (nothing is carried backwards)', () => {
    const rows = costingRows();
    rows.exchange_rates = [rate(ID.FX, 'USD', '40', '2026-02-01', ID.S2)];
    expect(offlineCostReport(dbWith(rows), ID.V1).report.ok).toBe(false);
  });

  it('the latest rate on or before the quote day wins: 41 on 2026-01-01 beats 40 on 2025-12-01 (30 % x 1.5 x 41 = 18.45; total 28.55)', () => {
    const rows = costingRows();
    rows.exchange_rates = [rate(ID.FX, 'USD', '40', '2025-12-01', ID.S2), rate('00000000-0000-4000-8000-000000000051', 'USD', '41', '2026-01-01', ID.S2)];
    expect(offlineCostReport(dbWith(rows), ID.V1).report.total?.value).toBe('28.55');
  });

  it('a material with no price is a gap', () => {
    const rows = costingRows();
    rows.prices = rows.prices!.filter((p) => p.trade_material_id !== ID.C);
    const { report } = offlineCostReport(dbWith(rows), ID.V1);
    expect(report.ok).toBe(false);
    expect(report.missing.some((m) => m.materialId === ID.C)).toBe(true);
  });

  it('two quotes: the engine picks the better confidence (L1 at 25 beats L2 at 20): total 0.5 x 25 + 18 + 0.1 = 30.6', () => {
    const rows = costingRows();
    rows.prices!.push(price('00000000-0000-4000-8000-000000000043', ID.A, '25', 'EGP', ID.S1, '2026-01-01', 'L1_coa_batch'));
    expect(offlineCostReport(dbWith(rows), ID.V1).report.total?.value).toBe('30.6');
  });

  it('without a pulled snapshot there is nothing to cost with', () => {
    expect(() => offlineCostReport(openDatabase(':memory:'), ID.V1)).toThrow(/no snapshot/);
  });
});

describe('S-09 offline formulas', () => {
  let db: Db;
  let clock: ReturnType<typeof testClock>;
  beforeEach(() => {
    db = dbWith(costingRows());
    clock = testClock();
  });
  const L = (mat: string, pct: string | null, qs = false) => ({ trade_material_id: mat, percent_ww: pct, is_qs: qs, phase: null });

  it('creates a formula with a version 1 draft whose hash is the canonical hash of its lines, then costs it with the engine', () => {
    const { formulaId, versionId } = createFormula(db, { code: 'F-NEW', name: 'New', product_type: 'liquid_soap', tier: null, lines: [L(ID.A, '40'), L(ID.C, null, true)] }, clock);
    const detail = formulaDetail(db, formulaId)!;
    expect(detail.versions).toHaveLength(1);
    expect(detail.versions[0]!.hash).toBe(versionHash([
      { line_no: 1, trade_material_id: ID.A, percent_ww: '40', is_qs: false, phase: null, addition_temp_c: null },
      { line_no: 2, trade_material_id: ID.C, percent_ww: null, is_qs: true, phase: null, addition_temp_c: null },
    ]));
    // 40 % x 20 + q.s. 60 % x 0.5 = 8 + 0.3 = 8.3
    expect(offlineCostReport(db, versionId).report.total?.value).toBe('8.3');
    expect(listFormulas(db).find((f) => f.id === formulaId)).toMatchObject({ latest_version: 1, latest_status: 'draft', pending: true });
  });

  it('refuses bad input: no lines, percent out of range, text that is not a decimal, two q.s., unknown material, duplicate code', () => {
    const base = { code: 'F-X', name: 'x', product_type: 'p', tier: null };
    expect(() => createFormula(db, { ...base, lines: [] }, clock)).toThrow(/lines_required/);
    expect(() => createFormula(db, { ...base, lines: [L(ID.A, '100.5')] }, clock)).toThrow(/percent_invalid/);
    expect(() => createFormula(db, { ...base, lines: [L(ID.A, '1e2')] }, clock)).toThrow(/percent_invalid/);
    expect(() => createFormula(db, { ...base, lines: [L(ID.A, null, true), L(ID.B, null, true)] }, clock)).toThrow(/more_than_one_qs_line/);
    expect(() => createFormula(db, { ...base, lines: [L('nope', '10')] }, clock)).toThrow(/unknown_material/);
    expect(() => createFormula(db, { ...base, code: 'F-001', lines: [L(ID.A, '10')] }, clock)).toThrow(/code_taken/);
    expect(() => createFormula(db, { ...base, lines: [L(ID.A, '10', true)] }, clock)).toThrow(/percent_invalid|qs_line_has_percent/);
    expect(pendingEntries(db)).toHaveLength(0);
  });

  it('a new draft version of an approved formula is version 2, needs a reason, and leaves version 1 untouched', () => {
    expect(() => addDraftVersion(db, ID.F1, [L(ID.A, '100')], '  ', clock)).toThrow(OfflineError);
    const v2 = addDraftVersion(db, ID.F1, [L(ID.A, '60'), L(ID.B, '40')], 'adjust', clock);
    const detail = formulaDetail(db, ID.F1)!;
    expect(detail.versions.map((v) => [v.version, v.status])).toEqual([[2, 'draft'], [1, 'approved']]);
    expect(detail.versions[0]!.id).toBe(v2);
    expect(detail.versions[1]!.lines).toHaveLength(3);
  });

  it('replaceDraftLines rewrites a draft (and its hash) but never an approved version', () => {
    const v2 = addDraftVersion(db, ID.F1, [L(ID.A, '60'), L(ID.B, '40')], 'adjust', clock);
    const before = formulaDetail(db, ID.F1)!.versions[0]!.hash;
    replaceDraftLines(db, v2, [L(ID.A, '70'), L(ID.B, '30')], clock);
    const after = formulaDetail(db, ID.F1)!.versions[0]!;
    expect(after.hash).not.toBe(before);
    expect(after.lines.map((l) => l.percent_ww)).toEqual(['70', '30']);
    expect(() => replaceDraftLines(db, ID.V1, [L(ID.A, '100')], clock)).toThrow(/approved_version_immutable/);
  });

  it('addPrice needs a known source, an explicit confidence level, a plain decimal and a date; a quote is added, never edited', () => {
    const input = { trade_material_id: ID.A, amount: '22.5', currency: 'EGP', per_unit: 'kg', quoted_on: '2026-03-01', source_id: ID.S1, confidence: 'L2_supplier_tds' };
    expect(() => addPrice(db, { ...input, confidence: 'L9' }, clock)).toThrow(/confidence_invalid/);
    expect(() => addPrice(db, { ...input, amount: '-1' }, clock)).toThrow(/amount_invalid/);
    expect(() => addPrice(db, { ...input, quoted_on: 'March' }, clock)).toThrow(/date_invalid/);
    expect(() => addPrice(db, { ...input, source_id: 'nope' }, clock)).toThrow(/unknown_source/);
    const id = addPrice(db, input, clock);
    expect(toWire('prices', db.prepare('SELECT * FROM prices WHERE id = ?').get(id) as Record<string, unknown>).amount).toBe('22.5');
    expect(pendingEntries(db).filter((e) => e.table_name === 'prices')).toHaveLength(1);
    // the new quote is on the same day with the same confidence but a later entry; the engine picks by confidence then date, so it is
    // reported (not silently chosen) when it ties: the cost still computes
    expect(offlineCostReport(db, ID.V1).report.ok).toBe(true);
  });
});

describe('S-09 LocalApi', () => {
  it('weighing sheet: 100 kg of 50/30/20 at 1 g resolution = 50000 / 30000 / 20000 g; no resolution = missing, not a default', () => {
    const db = dbWith(costingRows());
    const api = new LocalApi(db, testClock(), { licensePublicKey: null, knownPlans: ['free'], readLicense: () => null });
    const sheet = api.weighing(ID.V1, '100', '1');
    expect(sheet.ok).toBe(true);
    if (sheet.ok) {
      expect(sheet.value.lines.map((l) => l.weighG)).toEqual(['50000', '30000', '20000']);
      expect(sheet.value.totalWeighG).toBe('100000');
    }
    const none = api.weighing(ID.V1, '100', '');
    expect(none.ok).toBe(false);
  });

  it('a license bound to a device is checked against the id the install keeps for sync: valid on that device, wrong_device on another (U-09)', () => {
    const fixture = (name: string): string => readFileSync(new URL(`./fixtures/license/${name}`, import.meta.url), 'utf8');
    const publicKey = fixture('public-key.txt').trim();
    const plans = (JSON.parse(readFileSync(new URL('../db/plans.json', import.meta.url), 'utf8')) as { plans: string[] }).plans;
    const clock = testClock();
    const on = (deviceId: string) => {
      const db = dbWith(costingRows());
      db.prepare("UPDATE sync_meta SET value = ? WHERE key = 'device_id'").run(deviceId);
      db.prepare('UPDATE tenants SET name = ?').run('Test Tenant');

      return new LocalApi(db, clock, { licensePublicKey: publicKey, knownPlans: plans, readLicense: () => fixture('device.lic') });
    };
    // device.lic: issued for device-1 with a throwaway key, valid 2026-12-01 .. 2027-12-01; the test clock says 2026-12-02
    expect(on('device-1').status().license.status).toBe('valid');
    expect(on('device-2').status().license.status).toBe('wrong_device');
  });

  it('clock guard (U-09): a clock set back 0h / 23h / 24h is tolerated, 25h invalidates the offline license until online time is confirmed', () => {
    const fixture = (name: string): string => readFileSync(new URL(`./fixtures/license/${name}`, import.meta.url), 'utf8');
    const publicKey = fixture('public-key.txt').trim();
    const plans = (JSON.parse(readFileSync(new URL('../db/plans.json', import.meta.url), 'utf8')) as { plans: string[] }).plans;
    const db = dbWith(costingRows());
    db.prepare('UPDATE tenants SET name = ?').run('Test Tenant');
    let iso = '2026-12-05T12:00:00Z';
    const clock = { ...testClock(), now: () => iso };
    const api = new LocalApi(db, clock, { licensePublicKey: publicKey, knownPlans: plans, readLicense: () => fixture('valid.lic') });
    const at = (time: string): string => {
      iso = time;
      return api.license().status;
    };

    expect(at('2026-12-05T12:00:00Z')).toBe('valid'); // first sighting: the mark is now 12-05 12:00
    expect(at('2026-12-05T12:00:00Z')).toBe('valid'); // 0h
    expect(at('2026-12-04T13:00:00Z')).toBe('valid'); // 23h back
    expect(at('2026-12-04T12:00:00Z')).toBe('valid'); // exactly 24h back
    expect(at('2026-12-04T11:00:00Z')).toBe('clock_rolled_back'); // 25h back
    expect(at('2026-12-02T00:00:00Z')).toBe('clock_rolled_back'); // days back stays blocked
    api.confirmOnlineTime('2026-12-02T00:00:00Z');
    expect(at('2026-12-02T00:00:00Z')).toBe('valid'); // cleared by online time
    expect(() => api.confirmOnlineTime('not a time')).toThrow();
  });

  it('status reports counts, the pending changes and the license state without any network', () => {
    const db = dbWith(costingRows());
    const api = new LocalApi(db, testClock(), { licensePublicKey: null, knownPlans: ['free'], readLicense: () => null });
    const s = api.status();
    expect(s).toMatchObject({ hasSnapshot: true, counts: { formulas: 1, trade_materials: 3, prices: 3 }, pendingChanges: 0, openConflicts: 0 });
    expect(s.license.status).toBe('missing');
  });
});
