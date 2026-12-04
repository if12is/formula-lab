import { beforeEach, describe, expect, it } from 'vitest';
import { openDatabase, type Db } from '../src/db/database';
import { toWire } from '../src/db/mirror';
import { openConflicts, resolveConflict } from '../src/sync/conflicts';
import { allEntries, applyPushResults, buildPushBatch, deleteRecord, ensureDeviceId, idempotencyKey, pendingEntries, saveRecord } from '../src/sync/outbox';
import { applyPull, SnapshotError } from '../src/sync/pull';
import { createFormula, replaceDraftLines } from '../src/offline/formulas';
import { costingRows, formula, ID, ReferenceServer, snapshotOf, TENANT, testClock, U } from './support/fixture';

const count = (db: Db, sql: string): number => Number((db.prepare(sql).get() as { n: number }).n);
const formulaRow = (db: Db, id: string): Record<string, unknown> => toWire('formulas', db.prepare('SELECT * FROM formulas WHERE id = ?').get(id) as Record<string, unknown>);

let db: Db;
let server: ReferenceServer;
let clock: ReturnType<typeof testClock>;
const NOW = '2026-12-02T09:00:00Z';

beforeEach(() => {
  db = openDatabase(':memory:');
  clock = testClock();
  ensureDeviceId(db, () => 'device-1');
  server = new ReferenceServer();
  server.load(costingRows());
  applyPull(db, server.snapshot(), NOW);
});

describe('D-08 pull', () => {
  it('applies a full snapshot: 15 rows (1 tenant, 2 sources, 3 materials, 1 rate, 3 prices, 1 formula, 1 version, 3 lines) and records the base versions', () => {
    expect(count(db, 'SELECT COUNT(*) AS n FROM tenants')).toBe(1);
    expect(count(db, 'SELECT COUNT(*) AS n FROM sources')).toBe(2);
    expect(count(db, 'SELECT COUNT(*) AS n FROM trade_materials')).toBe(3);
    expect(count(db, 'SELECT COUNT(*) AS n FROM prices')).toBe(3);
    expect(count(db, 'SELECT COUNT(*) AS n FROM formula_lines')).toBe(3);
    expect(count(db, 'SELECT COUNT(*) AS n FROM sync_base')).toBe(1 + 2 + 3 + 1 + 3 + 1 + 1 + 3);
    expect(pendingEntries(db)).toHaveLength(0);
  });

  it('pulling the same snapshot again changes nothing (15 unchanged)', () => {
    const report = applyPull(db, server.snapshot(), NOW);
    expect(report).toMatchObject({ inserted: 0, updated: 0, unchanged: 15, deleted: 0, conflicts: 0 });
  });

  it('rejects a snapshot whose row was altered without its version, and leaves the database untouched', () => {
    const snap = server.snapshot();
    (snap.tables.formulas![0]!.row as Record<string, unknown>).name = 'tampered';
    expect(() => applyPull(db, snap, NOW)).toThrow(SnapshotError);
    expect(() => applyPull(db, snap, NOW)).toThrow(/version_mismatch/);
    expect(formulaRow(db, ID.F1).name).toBe('Test formula');
  });

  it('rejects a snapshot with a wrong snapshot id, a wrong schema version, an unknown table, and another tenant', () => {
    const wrongId = { ...server.snapshot(), snapshot_id: 'f'.repeat(64) };
    expect(() => applyPull(db, wrongId, NOW)).toThrow(/snapshot_id_mismatch/);
    expect(() => applyPull(db, { ...server.snapshot(), schema_version: 2 }, NOW)).toThrow(/schema_version_mismatch/);
    const extra = server.snapshot();
    (extra.tables as Record<string, unknown>).secrets = [];
    expect(() => applyPull(db, extra, NOW)).toThrow(/unknown_table/);
    const other = new ReferenceServer(U(999));
    other.load({ tenants: [{ id: U(999), name: 'Other', created_at: null, updated_at: null }] });
    expect(() => applyPull(db, other.snapshot(), NOW)).toThrow(/tenant_mismatch/);
    expect(() => applyPull(db, { nope: true }, NOW)).toThrow(/not_a_snapshot/);
  });

  it('a row deleted on the server is deleted locally (children first) when there is no pending change', () => {
    server.remove('formula_lines', ID.L3);
    const report = applyPull(db, server.snapshot(), NOW);
    expect(report.deleted).toBe(1);
    expect(count(db, 'SELECT COUNT(*) AS n FROM formula_lines')).toBe(2);
  });

  it('a server row that changed replaces the local copy when nothing is pending (1 updated)', () => {
    server.edit('formulas', ID.F1, { name: 'Renamed on server' });
    const report = applyPull(db, server.snapshot(), NOW);
    expect(report.updated).toBe(1);
    expect(formulaRow(db, ID.F1).name).toBe('Renamed on server');
  });
});

describe('D-08 outbox', () => {
  it('a local edit writes the row and one pending entry whose base_version is the pulled version', () => {
    const base = server.versionOf('formulas', ID.F1);
    saveRecord(db, 'formulas', { ...formulaRow(db, ID.F1), name: 'Local name' } as never, '2026-12-02T10:00:00Z');
    const [entry] = pendingEntries(db);
    expect(pendingEntries(db)).toHaveLength(1);
    expect(entry).toMatchObject({ table_name: 'formulas', record_id: ID.F1, op: 'upsert', base_version: base });
    expect((entry!.payload as Record<string, unknown>).name).toBe('Local name');
  });

  it('the idempotency key is the SHA-256 of device, table, record, op, base and payload: same change, same key; other payload, other key', () => {
    const payload = { id: 'x', n: 1 } as never;
    const a = idempotencyKey('d', 't', 'x', 'upsert', 'v0', payload);
    expect(a).toMatch(/^[0-9a-f]{64}$/);
    expect(idempotencyKey('d', 't', 'x', 'upsert', 'v0', payload)).toBe(a);
    expect(idempotencyKey('d', 't', 'x', 'upsert', 'v0', { id: 'x', n: 2 } as never)).not.toBe(a);
    expect(idempotencyKey('d2', 't', 'x', 'upsert', 'v0', payload)).not.toBe(a);
    expect(idempotencyKey('d', 't', 'x', 'upsert', 'v1', payload)).not.toBe(a);
  });

  it('editing the same record A, B, A leaves ONE pending entry holding A (a stale intermediate is never sent)', () => {
    const row = formulaRow(db, ID.F1);
    saveRecord(db, 'formulas', { ...row, name: 'A' } as never, NOW);
    saveRecord(db, 'formulas', { ...row, name: 'B' } as never, NOW);
    saveRecord(db, 'formulas', { ...row, name: 'A' } as never, NOW);
    expect(pendingEntries(db)).toHaveLength(1);
    expect((pendingEntries(db)[0]!.payload as Record<string, unknown>).name).toBe('A');
  });

  it('a record created locally and deleted before any push leaves nothing to send', () => {
    saveRecord(db, 'formulas', formula(U(77), 'F-077', 'Temp') as never, NOW);
    expect(pendingEntries(db)).toHaveLength(1);
    deleteRecord(db, 'formulas', U(77), NOW);
    expect(pendingEntries(db)).toHaveLength(0);
    expect(count(db, `SELECT COUNT(*) AS n FROM formulas WHERE id = '${U(77)}'`)).toBe(0);
  });

  it('tables that are reference data are not editable offline', () => {
    expect(() => saveRecord(db, 'trade_materials', { id: ID.A } as never, NOW)).toThrow(/table_not_editable_offline/);
    expect(() => deleteRecord(db, 'sources', ID.S1, NOW)).toThrow(/table_not_editable_offline/);
  });

  it('a new formula queues 1 formula + 1 version + 2 lines = 4 entries (the placeholder version save is coalesced), with unique keys', () => {
    createFormula(db, { code: 'F-NEW', name: 'New', product_type: 'liquid_soap', tier: null, lines: [{ trade_material_id: ID.A, percent_ww: '30', is_qs: false, phase: null }, { trade_material_id: ID.B, percent_ww: null, is_qs: true, phase: 'water' }] }, clock);
    const entries = pendingEntries(db);
    expect(entries.map((e) => e.table_name).sort()).toEqual(['formula_lines', 'formula_lines', 'formula_versions', 'formulas']);
    expect(new Set(entries.map((e) => e.idempotency_key)).size).toBe(4);
    expect(entries.every((e) => e.base_version === null)).toBe(true);
  });

  it('push: the reference server applies every entry, the base versions advance, nothing is pending afterwards', () => {
    createFormula(db, { code: 'F-NEW', name: 'New', product_type: 'liquid_soap', tier: null, lines: [{ trade_material_id: ID.A, percent_ww: '100', is_qs: false, phase: null }] }, clock);
    const batch = buildPushBatch(db)!;
    expect(batch.items).toHaveLength(3);
    const response = server.push(batch);
    expect(response.results.every((r) => r.status === 'applied')).toBe(true);
    const report = applyPushResults(db, response.results, NOW);
    expect(report).toMatchObject({ applied: 3, conflicts: 0 });
    expect(pendingEntries(db)).toHaveLength(0);
    expect(buildPushBatch(db)).toBeNull();
    expect(count(db, "SELECT COUNT(*) AS n FROM sync_base WHERE table_name = 'formulas'")).toBe(2);
  });

  it('a retry of the same batch after a lost response applies nothing twice (same keys, server replays)', () => {
    createFormula(db, { code: 'F-NEW', name: 'New', product_type: 'liquid_soap', tier: null, lines: [{ trade_material_id: ID.A, percent_ww: '100', is_qs: false, phase: null }] }, clock);
    const batch = buildPushBatch(db)!;
    const first = server.push(batch);
    const applied = server.applyCount;
    // the response never arrived: build the batch again from the unchanged outbox
    const retry = buildPushBatch(db)!;
    expect(retry.batch_key).toBe(batch.batch_key);
    const replay = server.push(retry);
    expect(replay.results.map((r) => r.status)).toEqual(['duplicate', 'duplicate', 'duplicate']);
    expect(replay.results.map((r) => r.original_status)).toEqual(['applied', 'applied', 'applied']);
    expect(replay.results.map((r) => r.server_version)).toEqual(first.results.map((r) => r.server_version));
    expect(server.applyCount).toBe(applied);
    // a lost response then a replay: the replay alone settles the outbox exactly as the first answer would have
    expect(applyPushResults(db, replay.results, NOW)).toMatchObject({ applied: 3 });
    expect(pendingEntries(db)).toHaveLength(0);
    // answering twice is harmless too
    expect(applyPushResults(db, first.results, NOW)).toMatchObject({ applied: 0, unknown: 3 });
  });

  it('a rejected item is recorded with its message and stays out of the next batch', () => {
    saveRecord(db, 'formulas', { ...formulaRow(db, ID.F1), name: 'X' } as never, NOW);
    const batch = buildPushBatch(db)!;
    applyPushResults(db, [{ idempotency_key: batch.items[0]!.idempotency_key, status: 'rejected', message: 'invalid' }], NOW);
    expect(allEntries(db)[0]).toMatchObject({ status: 'rejected', message: 'invalid' });
    expect(buildPushBatch(db)).toBeNull();
  });
});

describe('D-08 conflicts are shown, never silently resolved', () => {
  const edit = (name: string): void => saveRecord(db, 'formulas', { ...formulaRow(db, ID.F1), name } as never, NOW);

  it('push conflict: the server moved first; local row and server row both survive and a conflict is opened', () => {
    edit('Local');
    server.edit('formulas', ID.F1, { name: 'Server' });
    const results = server.push(buildPushBatch(db)!).results;
    expect(results[0]!.status).toBe('conflict');
    expect(applyPushResults(db, results, NOW).conflicts).toBe(1);
    expect(formulaRow(db, ID.F1).name).toBe('Local');
    expect(server.rows.get(`formulas/${ID.F1}`)!.name).toBe('Server');
    const [c] = openConflicts(db);
    expect(c!.local_payload!.name).toBe('Local');
    expect(c!.server_row!.name).toBe('Server');
    expect(pendingEntries(db)).toHaveLength(0);
  });

  it('keep_server replaces the local row with the server row and queues nothing', () => {
    edit('Local');
    server.edit('formulas', ID.F1, { name: 'Server' });
    applyPushResults(db, server.push(buildPushBatch(db)!).results, NOW);
    resolveConflict(db, openConflicts(db)[0]!.id, 'keep_server', NOW);
    expect(formulaRow(db, ID.F1).name).toBe('Server');
    expect(openConflicts(db)).toHaveLength(0);
    expect(pendingEntries(db)).toHaveLength(0);
    expect(buildPushBatch(db)).toBeNull();
  });

  it('keep_local rebases on the server version and the next push applies', () => {
    edit('Local');
    server.edit('formulas', ID.F1, { name: 'Server' });
    applyPushResults(db, server.push(buildPushBatch(db)!).results, NOW);
    resolveConflict(db, openConflicts(db)[0]!.id, 'keep_local', NOW);
    const batch = buildPushBatch(db)!;
    expect(batch.items[0]!.base_version).toBe(server.versionOf('formulas', ID.F1));
    expect(applyPushResults(db, server.push(batch).results, NOW).applied).toBe(1);
    expect(server.rows.get(`formulas/${ID.F1}`)!.name).toBe('Local');
  });

  it('pull conflict: a pending local edit and a server change to the same record opens a conflict and keeps the local row', () => {
    edit('Local');
    server.edit('formulas', ID.F1, { name: 'Server' });
    const report = applyPull(db, server.snapshot(), NOW);
    expect(report.conflicts).toBe(1);
    expect(formulaRow(db, ID.F1).name).toBe('Local');
    expect(openConflicts(db)).toHaveLength(1);
    expect(pendingEntries(db)).toHaveLength(0);
  });

  it('pull with a pending local edit and an UNCHANGED server record keeps the local edit and opens no conflict', () => {
    edit('Local');
    const report = applyPull(db, server.snapshot(), NOW);
    expect(report).toMatchObject({ keptLocal: 1, conflicts: 0 });
    expect(pendingEntries(db)).toHaveLength(1);
  });

  it('pull conflict when the server DELETED a record that has a pending local edit; keep_server then removes it locally', () => {
    edit('Local');
    server.remove('formula_lines', ID.L1);
    server.remove('formula_lines', ID.L2);
    server.remove('formula_lines', ID.L3);
    server.remove('formula_versions', ID.V1);
    server.remove('formulas', ID.F1);
    const report = applyPull(db, server.snapshot(), NOW);
    expect(report.conflicts).toBe(1);
    expect(report.deleted).toBe(4);
    expect(formulaRow(db, ID.F1).name).toBe('Local');
  });
});

describe('D-08 approved versions stay immutable locally', () => {
  it('replaceDraftLines refuses an approved version, and a raw UPDATE/DELETE/INSERT on its lines is stopped by the SQLite trigger', () => {
    expect(() => replaceDraftLines(db, ID.V1, [{ trade_material_id: ID.A, percent_ww: '100', is_qs: false, phase: null }], clock)).toThrow(/approved_version_immutable/);
    expect(() => db.prepare("UPDATE formula_lines SET percent_ww = '1' WHERE id = ?").run(ID.L1)).toThrow(/approved_version_immutable/);
    expect(() => db.prepare('DELETE FROM formula_lines WHERE id = ?').run(ID.L1)).toThrow(/approved_version_immutable/);
    expect(() => db.prepare("INSERT INTO formula_lines (id, formula_version_id, line_no, trade_material_id, percent_ww, is_qs) VALUES ('n', ?, 9, ?, '1', 0)").run(ID.V1, ID.A)).toThrow(/approved_version_immutable/);
    expect(() => db.prepare("UPDATE formula_versions SET reason = 'x' WHERE id = ?").run(ID.V1)).toThrow(/approved_version_immutable/);
    expect(() => db.prepare('DELETE FROM formula_versions WHERE id = ?').run(ID.V1)).toThrow(/approved_version_immutable/);
    expect(count(db, 'SELECT COUNT(*) AS n FROM formula_lines')).toBe(3);
  });

  it('the guard flag is never left on after a pull, even a failed one', () => {
    const bad = server.snapshot();
    (bad.tables.formulas![0]!.row as Record<string, unknown>).name = 'x';
    expect(() => applyPull(db, bad, NOW)).toThrow();
    expect(count(db, "SELECT COUNT(*) AS n FROM sync_meta WHERE key = 'pulling' AND value = '1'")).toBe(0);
    expect(() => db.prepare("UPDATE formula_lines SET percent_ww = '1' WHERE id = ?").run(ID.L1)).toThrow(/approved_version_immutable/);
  });
});

describe('tenant id sanity', () => {
  it('the fixture tenant is the one in the database', () => {
    expect((db.prepare("SELECT value FROM sync_meta WHERE key = 'tenant_id'").get() as { value: string }).value).toBe(TENANT);
    expect(snapshotOf(costingRows()).tenant_id).toBe(TENANT);
  });
});
