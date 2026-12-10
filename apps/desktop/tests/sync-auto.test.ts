import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it } from 'vitest';
import { openDatabase, type Db } from '../src/db/database';
import { toWire } from '../src/db/mirror';
import { AutoSync, autoSyncActive, type AutoSyncConfig, type TickOutcome } from '../src/sync/auto-sync';
import { openConflicts } from '../src/sync/conflicts';
import { allEntries, buildPushBatch, ensureDeviceId, idempotencyKey, pendingEntries, saveRecord } from '../src/sync/outbox';
import { applyChanges, applyPull, SnapshotError } from '../src/sync/pull';
import { cursorOf, syncOnce } from '../src/sync/runner';
import { parseSyncConfig } from '../src/sync/sync-config';
import { createTransport, TransportError, type FetchLike, type SyncTransport } from '../src/sync/transport';
import { createFormula } from '../src/offline/formulas';
import { costingRows, ID, ReferenceServer, testClock, U } from './support/fixture';

const NOW = '2026-12-02T09:00:00Z';
const count = (db: Db, sql: string): number => Number((db.prepare(sql).get() as { n: number }).n);
const formulaRow = (db: Db, id: string): Record<string, unknown> => toWire('formulas', db.prepare('SELECT * FROM formulas WHERE id = ?').get(id) as Record<string, unknown>);

let db: Db;
let server: ReferenceServer;
let clock: ReturnType<typeof testClock>;

/** A transport that talks to the in-memory reference server, counting calls. */
function direct(): SyncTransport & { pushes: number; pulls: number } {
  const t = {
    pushes: 0,
    pulls: 0,
    push: async (batch: Parameters<SyncTransport['push']>[0]) => { t.pushes += 1; return server.push(batch); },
    pull: async (since: number) => { t.pulls += 1; return server.pull(since, 2); },
  };
  return t;
}

beforeEach(() => {
  db = openDatabase(':memory:');
  clock = testClock();
  ensureDeviceId(db, () => 'device-1');
  server = new ReferenceServer();
  server.load(costingRows());
  applyPull(db, server.snapshot(), NOW);
});

describe('V-07 incremental pull', () => {
  it('applies a page of changes: an upsert of a new record, an update, and a delete, then saves the cursor', () => {
    server.edit('formulas', ID.F1, { name: 'Renamed on server' });
    server.edit('formulas', U(300), { id: U(300), tenant_id: server.tenant, code: 'F-002', name: 'Second', product_type: 'liquid_soap', tier: null, created_at: '2026-12-01 10:00:00', updated_at: '2026-12-01 10:00:00' });
    server.remove('prices', ID.P_C);
    const report = applyChanges(db, server.pull(0), NOW);
    expect(report).toMatchObject({ inserted: 1, updated: 1, deleted: 1, conflicts: 0, cursor: 3, hasMore: false });
    expect(formulaRow(db, ID.F1).name).toBe('Renamed on server');
    expect(count(db, 'SELECT COUNT(*) AS n FROM formulas')).toBe(2);
    expect(count(db, 'SELECT COUNT(*) AS n FROM prices')).toBe(2);
    expect(cursorOf(db)).toBe(3); // saved in the same transaction as the page
  });

  it('a page is verified first: a row altered without its version is refused and nothing is applied', () => {
    server.edit('formulas', ID.F1, { name: 'Renamed' });
    const page = server.pull(0);
    (page.changes[0]!.row as Record<string, unknown>).name = 'tampered';
    expect(() => applyChanges(db, page, NOW)).toThrow(/version_mismatch/);
    expect(formulaRow(db, ID.F1).name).toBe('Test formula');
    expect(() => applyChanges(db, { ...server.pull(0), schema_version: 99 }, NOW)).toThrow(SnapshotError);
  });

  it('a server change to a record with a pending local edit is a conflict and the local row survives (same rule as a snapshot)', () => {
    saveRecord(db, 'formulas', { ...formulaRow(db, ID.F1), name: 'Local' } as never, NOW);
    server.edit('formulas', ID.F1, { name: 'Server' });
    expect(applyChanges(db, server.pull(0), NOW)).toMatchObject({ conflicts: 1, updated: 0 });
    expect(formulaRow(db, ID.F1).name).toBe('Local');
    expect(openConflicts(db)).toHaveLength(1);
    expect(pendingEntries(db)).toHaveLength(0);
  });

  it('a server delete of a record with a pending edit is a conflict; with no pending edit it removes the row', () => {
    saveRecord(db, 'formulas', { ...formulaRow(db, ID.F1), name: 'Local' } as never, NOW);
    server.remove('prices', ID.P_C);
    server.remove('formulas', ID.F1);
    const report = applyChanges(db, server.pull(0), NOW);
    expect(report).toMatchObject({ deleted: 1, conflicts: 1 });
    expect(openConflicts(db)[0]).toMatchObject({ table_name: 'formulas', server_row: null });
  });

  it('an unchanged record in a page is counted unchanged (replaying a page changes nothing)', () => {
    server.edit('formulas', ID.F1, { name: 'Renamed' });
    const page = server.pull(0);
    applyChanges(db, page, NOW);
    expect(applyChanges(db, page, NOW)).toMatchObject({ inserted: 0, updated: 0, unchanged: 1 });
  });
});

describe('V-07 push batches never cut a formula in two', () => {
  const addFormula = (code: string): void => {
    createFormula(db, { code, name: code, product_type: 'liquid_soap', tier: null, lines: [{ trade_material_id: ID.A, percent_ww: '60', is_qs: false, phase: null }, { trade_material_id: ID.B, percent_ww: '40', is_qs: false, phase: null }] }, clock);
  };

  it('three new formulas of 4 entries each with limit 6 go as 4 + 4 + 4 entries, each formula whole', () => {
    addFormula('F-A');
    addFormula('F-B');
    addFormula('F-C');
    const sizes: number[] = [];
    for (let batch = buildPushBatch(db, 6); batch !== null; batch = buildPushBatch(db, 6)) {
      sizes.push(batch.items.length);
      const tables = batch.items.map((i) => i.table);
      expect(tables.filter((t) => t === 'formulas')).toHaveLength(1);
      expect(tables.filter((t) => t === 'formula_lines')).toHaveLength(2);
      for (const item of batch.items) {
        db.prepare("UPDATE outbox SET status = 'applied' WHERE idempotency_key = ?").run(item.idempotency_key);
      }
    }
    expect(sizes).toEqual([4, 4, 4]);
  });

  it('a unit larger than the limit goes alone instead of being cut', () => {
    addFormula('F-A');
    expect(buildPushBatch(db, 2)!.items).toHaveLength(4);
  });
});

describe('V-07 sync cycle', () => {
  it('pushes the pending change, pulls the server changes in pages of 2, and ends with the cursor at the feed head and nothing pending', async () => {
    createFormula(db, { code: 'F-NEW', name: 'New', product_type: 'liquid_soap', tier: null, lines: [{ trade_material_id: ID.A, percent_ww: '100', is_qs: false, phase: null }] }, clock);
    server.edit('prices', ID.P_A, { amount: '21' });
    server.edit('prices', ID.P_C, { amount: '0.6' });
    server.edit('prices', ID.P_B, { amount: '1.6' });
    const transport = direct();
    const report = await syncOnce(db, transport, () => NOW);
    expect(report.pushed).toMatchObject({ applied: 3, conflicts: 0 });
    expect(transport.pushes).toBe(1);
    // 3 price edits + the 3 entries the device itself pushed = 6 feed entries, 2 per page
    expect(report.pulled.pages).toBe(3);
    expect(report.cursor).toBe(server.feed.length);
    expect(report.serverTime).toBeNull(); // the reference server sent no time (an older server)
    expect(pendingEntries(db)).toHaveLength(0);
    expect(count(db, "SELECT COUNT(*) AS n FROM prices WHERE amount IN ('21', '0.6', '1.6')")).toBe(3);
    // a second cycle with nothing new asks once and changes nothing
    const again = await syncOnce(db, transport, () => NOW);
    expect(again).toMatchObject({ pushed: { applied: 0 }, pulled: { pages: 1, inserted: 0, updated: 0 } });
  });

  it('a conflict on push is parked here and the server person\'s keep_server decision settles it on the next cycle', async () => {
    saveRecord(db, 'formulas', { ...formulaRow(db, ID.F1), name: 'Local' } as never, NOW);
    const key = pendingEntries(db)[0]!.idempotency_key;
    server.edit('formulas', ID.F1, { name: 'Server' });
    const transport = direct();
    const first = await syncOnce(db, transport, () => NOW);
    expect(first.pushed.conflicts).toBe(1);
    expect(openConflicts(db)).toHaveLength(1);
    expect(formulaRow(db, ID.F1).name).toBe('Server'); // the pull took the server row; the device's edit stays in the conflict, shown to a person
    server.resolutions.push({ seq: 99, conflict_id: 1, decision: 'keep_server', decided_at: NOW, idempotency_keys: [key] });
    server.feed.push({ seq: server.feed.length + 1, table: 'formulas', id: ID.F1, op: 'upsert' }); // a pull page must exist to carry it
    const second = await syncOnce(db, transport, () => NOW);
    expect(second.settled).toEqual({ settled: 1, ignored: 0 });
    expect(openConflicts(db)).toHaveLength(0);
    expect(allEntries(db)[0]!.status).toBe('superseded');
  });

  it('a keep_local decision marks the entries applied; a decision for a conflict this device does not know is ignored', async () => {
    saveRecord(db, 'formulas', { ...formulaRow(db, ID.F1), name: 'Local' } as never, NOW);
    const key = pendingEntries(db)[0]!.idempotency_key;
    server.edit('formulas', ID.F1, { name: 'Server' });
    const transport = direct();
    await syncOnce(db, transport, () => NOW);
    server.edit('formulas', ID.F1, { name: 'Local' }); // what the server holds after it applied the device's change
    server.resolutions.push({ seq: 98, conflict_id: 1, decision: 'keep_local', decided_at: NOW, idempotency_keys: [key] }, { seq: 99, conflict_id: 2, decision: 'merge', decided_at: NOW, idempotency_keys: ['f'.repeat(64)] });
    const report = await syncOnce(db, transport, () => NOW);
    expect(report.settled).toEqual({ settled: 1, ignored: 1 });
    expect(allEntries(db)[0]!.status).toBe('applied');
    expect(formulaRow(db, ID.F1).name).toBe('Local');
  });

  it('the idempotency key matches the golden vector the server tests also assert (PHP and TypeScript compute the same SHA-256)', () => {
    const key = idempotencyKey('device-one', 'formulas', U(1), 'upsert', null, { id: U(1), n: 5, name: 'x', flag: true, none: null });
    expect(key).toBe('3126311a92914971f97515c30d0f3fda4f6283e81da98a4ac52066ef5c9db399');
  });
});

describe('V-07 transport', () => {
  const ok = (body: unknown): FetchLike => async () => ({ ok: true, status: 200, json: async () => body });
  const make = (fetch: FetchLike, allowed = true, licence: string | null = 'LIC'): SyncTransport =>
    createTransport({ baseUrl: 'https://example.test/', licence: () => licence, deviceId: () => 'device-1', networkAllowed: () => allowed, fetch, encodeBase64: (t) => `b64(${t})` });

  it('sends the licence as a bearer secret with the device id, to the right path, and returns the body', async () => {
    const seen: { url: string; headers: Record<string, string>; method: string }[] = [];
    const t = make(async (url, init) => { seen.push({ url, headers: init.headers, method: init.method }); return { ok: true, status: 200, json: async () => ({ results: [] }) }; });
    await t.push({ device_id: 'device-1', tenant_id: U(1), batch_key: 'k', items: [] });
    await t.pull(7);
    expect(seen.map((s) => s.url)).toEqual(['https://example.test/api/sync/push', 'https://example.test/api/sync/pull?since=7']);
    expect(seen[0]!.headers).toMatchObject({ Authorization: 'Licence b64(LIC)', 'X-Device-Id': 'device-1' });
    expect(seen.map((s) => s.method)).toEqual(['POST', 'GET']);
  });

  it('never calls the network without permission, without a licence, or over plain http (except localhost)', async () => {
    let calls = 0;
    const counting: FetchLike = async () => { calls += 1; return { ok: true, status: 200, json: async () => ({}) }; };
    await expect(make(counting, false).pull(0)).rejects.toMatchObject({ code: 'network_not_allowed' });
    await expect(make(counting, true, null).pull(0)).rejects.toMatchObject({ code: 'no_licence' });
    expect(calls).toBe(0);
    expect(() => createTransport({ baseUrl: 'http://example.test', licence: () => 'L', deviceId: () => 'd', networkAllowed: () => true, fetch: counting, encodeBase64: (t) => t })).toThrow(TransportError);
    expect(() => createTransport({ baseUrl: 'http://localhost:8000', licence: () => 'L', deviceId: () => 'd', networkAllowed: () => true, fetch: counting, encodeBase64: (t) => t })).not.toThrow();
  });

  it('an HTTP error status is a TransportError carrying the status (the cycle stops, nothing already applied is undone)', async () => {
    const t = make(async () => ({ ok: false, status: 403, json: async () => ({}) }));
    await expect(t.pull(0)).rejects.toMatchObject({ code: 'http_error', status: 403 });
    expect(ok({})).toBeTypeOf('function');
  });
});

describe('V-07 auto sync timer', () => {
  const report = { pushed: { applied: 0, conflicts: 0, rejected: 0, unknown: 0 }, pulled: { pages: 1, inserted: 0, updated: 0, deleted: 0, conflicts: 0 }, settled: { settled: 0, ignored: 0 }, cursor: 0, serverTime: null };

  function harness(initial: Partial<AutoSyncConfig> = {}) {
    const state = { config: { enabled: true, intervalSeconds: 60, ...initial } as AutoSyncConfig, allowed: true, cycles: 0, release: null as (() => void) | null, outcomes: [] as TickOutcome[], scheduled: [] as { ms: number; stopped: boolean }[], fail: false };
    const auto = new AutoSync({
      config: () => state.config,
      networkAllowed: () => state.allowed,
      cycle: async () => {
        state.cycles += 1;
        if (state.fail) {
          throw new Error('offline');
        }
        if (state.release === null) {
          return report;
        }
        await new Promise<void>((resolve) => { state.release = resolve; });
        return report;
      },
      schedule: (_tick, ms) => { const entry = { ms, stopped: false }; state.scheduled.push(entry); return () => { entry.stopped = true; }; },
      onResult: (outcome) => state.outcomes.push(outcome),
    });
    return { state, auto };
  }

  it('is off by default: the shipped config has no interval, parses to disabled, and start() creates no timer', () => {
    const shipped = parseSyncConfig({ autoSync: { enabled: false, intervalSeconds: null } });
    expect(shipped).toEqual({ serverUrl: null, autoSync: { enabled: false, intervalSeconds: null }, pushBatchLimit: 100 });
    // the shipped file itself: no server, no auto-sync, no interval
    expect(parseSyncConfig(JSON.parse(readFileSync(new URL('../db/sync-config.json', import.meta.url), 'utf8')))).toEqual(shipped);
    expect(parseSyncConfig(undefined).autoSync).toEqual({ enabled: false, intervalSeconds: null });
    const { state, auto } = harness({ enabled: false, intervalSeconds: null });
    expect(auto.start()).toBe(false);
    expect(state.scheduled).toHaveLength(0);
  });

  it('the server address must be https (or http on localhost); anything else parses to no server', () => {
    expect(parseSyncConfig({ serverUrl: ' https://sync.example.test ' }).serverUrl).toBe('https://sync.example.test');
    expect(parseSyncConfig({ serverUrl: 'http://127.0.0.1:8000' }).serverUrl).toBe('http://127.0.0.1:8000');
    expect(parseSyncConfig({ serverUrl: 'http://sync.example.test' }).serverUrl).toBeNull();
    expect(parseSyncConfig({ serverUrl: 42 }).serverUrl).toBeNull();
  });

  it('enabled without an interval is still off (no default interval is invented); a bad interval parses to null', () => {
    expect(autoSyncActive({ enabled: true, intervalSeconds: null })).toBe(false);
    expect(autoSyncActive({ enabled: true, intervalSeconds: 0 })).toBe(false);
    expect(parseSyncConfig({ autoSync: { enabled: true, intervalSeconds: -5 } }).autoSync.intervalSeconds).toBeNull();
    expect(parseSyncConfig({ autoSync: { enabled: true, intervalSeconds: 90 } }).autoSync).toEqual({ enabled: true, intervalSeconds: 90 });
  });

  it('starts one timer at the configured interval (90 s = 90000 ms); starting twice keeps the first; halt stops it', () => {
    const { state, auto } = harness({ intervalSeconds: 90 });
    expect(auto.start()).toBe(true);
    expect(auto.start()).toBe(true);
    expect(state.scheduled).toEqual([{ ms: 90000, stopped: false }]);
    auto.halt();
    expect(state.scheduled[0]!.stopped).toBe(true);
    expect(auto.started).toBe(false);
  });

  it('a tick without network permission never runs a cycle, and revoking the permission takes effect on the very next tick', async () => {
    const { state, auto } = harness();
    state.allowed = false;
    expect(await auto.tick()).toBe('skipped_no_permission');
    expect(state.cycles).toBe(0);
    state.allowed = true;
    expect(await auto.tick()).toBe('ran');
    state.allowed = false;
    expect(await auto.tick()).toBe('skipped_no_permission');
    expect(state.cycles).toBe(1);
  });

  it('a tick while a cycle is still running is skipped, not queued: 3 ticks, 1 cycle', async () => {
    const { state, auto } = harness();
    state.release = () => undefined;
    const first = auto.tick();
    expect(await auto.tick()).toBe('skipped_running');
    expect(await auto.tick()).toBe('skipped_running');
    state.release();
    expect(await first).toBe('ran');
    expect(state.cycles).toBe(1);
    state.release = null;
    expect(await auto.tick()).toBe('ran'); // the lock is released
  });

  it('a failed cycle is reported and the next tick tries again (no overlap lock left behind)', async () => {
    const { state, auto } = harness();
    state.fail = true;
    expect(await auto.tick()).toBe('failed');
    state.fail = false;
    expect(await auto.tick()).toBe('ran');
    expect(state.outcomes).toEqual(['failed', 'ran']);
  });

  it('switching the config off stops the cycles at once even though the timer is still scheduled', async () => {
    const { state, auto } = harness();
    auto.start();
    state.config = { enabled: false, intervalSeconds: 60 };
    expect(await auto.tick()).toBe('skipped_disabled');
    expect(state.cycles).toBe(0);
  });
});
