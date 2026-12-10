/**
 * Test support: builds snapshots (what `desktop:export` writes) from plain rows, and a reference "server" that applies pushes
 * with the conflict and idempotency rules the real endpoint must follow. All data here is FICTIONAL test data.
 */
import { MIRROR_SCHEMA, MIRROR_TABLES, type WireRow } from '../../src/db/mirror';
import { snapshotId } from '../../src/sync/snapshot-id';
import { SNAPSHOT_FORMAT, SNAPSHOT_VERSION, type ChangesPage, type PulledChange, type PulledResolution, type PushBatch, type PushResponse, type Snapshot } from '../../src/sync/types';
import { recordVersion } from '../../src/sync/version';
import type { Clock } from '../../src/offline/formulas';

export const TENANT = '00000000-0000-4000-8000-000000000001';
export const U = (n: number): string => `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;
export const TS = '2026-12-01 10:00:00';

export type Rows = Record<string, WireRow[]>;

export function snapshotOf(rows: Rows, meta: Partial<Snapshot['meta']> = {}, tenant = TENANT): Snapshot {
  const tables: Snapshot['tables'] = {};
  for (const t of MIRROR_TABLES) {
    tables[t] = (rows[t] ?? []).map((row) => ({ row, version: recordVersion(row) }));
  }
  const snap: Snapshot = {
    format: SNAPSHOT_FORMAT,
    version: SNAPSHOT_VERSION,
    schema_version: 1,
    tenant_id: tenant,
    snapshot_id: '',
    meta: { dataset_version: 'determinism-v1', base_currency: 'EGP', supported_currencies: ['EGP', 'USD', 'EUR'], ...meta },
    tables,
  };
  snap.snapshot_id = snapshotId(snap);
  return snap;
}

export const source = (id: string): WireRow => ({ id, tenant_id: null, kind: 'test', title: `TEST-${id.slice(-2)}`, url: null, license: null, retrieved_at: '2026-01-01', created_at: TS, updated_at: TS });
export const material = (id: string, name: string): WireRow => ({ id, tenant_id: null, trade_name: name, grade: null, function: null, is_mixture: false, status: 'active', item_kind: 'ingredient', is_fragrance: false, created_at: TS, updated_at: TS });
export const price = (id: string, mat: string, amount: string, currency: string, src: string, quotedOn = '2026-01-01', confidence = 'L2_supplier_tds'): WireRow => ({
  id, tenant_id: null, trade_material_id: mat, sanad_supplier_uuid: null, amount, currency, per_unit: 'kg', quoted_on: quotedOn, fx_rate: null, fx_source: null, source_id: src, confidence, created_at: TS, updated_at: TS,
});
export const rate = (id: string, from: string, r: string, date: string, src: string): WireRow => ({ id, tenant_id: null, from_currency: from, to_currency: 'EGP', rate: r, rate_date: date, source_id: src, confidence: 'L4_regulatory_db', created_at: TS, updated_at: TS });
export const formula = (id: string, code: string, name: string): WireRow => ({ id, tenant_id: TENANT, code, name, product_type: 'liquid_soap', tier: null, created_at: TS, updated_at: TS });
export const version = (id: string, formulaId: string, n: number, status: string, hash = 'a'.repeat(64)): WireRow => ({ id, formula_id: formulaId, version: n, hash, status, reason: n === 1 ? null : 'because', parent_version_id: null, created_at: TS });
export const line = (id: string, versionId: string, no: number, mat: string, pct: string | null, qs = false): WireRow => ({ id, formula_version_id: versionId, line_no: no, trade_material_id: mat, percent_ww: pct, is_qs: qs, phase: null, addition_temp_c: null });

/** Ids: M_A.. materials, S1 source. */
export const ID = { S1: U(10), S2: U(11), A: U(20), B: U(21), C: U(22), F1: U(30), V1: U(31), L1: U(32), L2: U(33), L3: U(34), P_A: U(40), P_B: U(41), P_C: U(42), FX: U(50) };

/**
 * The costing fixture, hand-computed in the tests: A 20 EGP/kg (50 %), B 1.5 USD/kg at 40 EGP per USD (30 %), C 0.5 EGP/kg (20 %).
 * 0.5 x 20 + 0.3 x 60 + 0.2 x 0.5 = 10 + 18 + 0.1 = 28.1 EGP per kg.
 */
export function costingRows(): Rows {
  return {
    tenants: [{ id: TENANT, name: 'Test Tenant', created_at: TS, updated_at: TS }],
    sources: [source(ID.S1), source(ID.S2)],
    trade_materials: [material(ID.A, 'Material A'), material(ID.B, 'Material B'), material(ID.C, 'Material C')],
    exchange_rates: [rate(ID.FX, 'USD', '40', '2026-01-01', ID.S2)],
    prices: [price(ID.P_A, ID.A, '20', 'EGP', ID.S1), price(ID.P_B, ID.B, '1.5', 'USD', ID.S1), price(ID.P_C, ID.C, '0.5', 'EGP', ID.S1)],
    formulas: [formula(ID.F1, 'F-001', 'Test formula')],
    formula_versions: [version(ID.V1, ID.F1, 1, 'approved')],
    formula_lines: [line(ID.L1, ID.V1, 1, ID.A, '50'), line(ID.L2, ID.V1, 2, ID.B, '30'), line(ID.L3, ID.V1, 3, ID.C, '20')],
  };
}

/** Deterministic ids and clock for tests. */
export function testClock(start = 1000): Clock & { advance: () => void } {
  let n = start;
  let t = 0;
  return {
    newId: () => U(n++),
    now: () => `2026-12-02T10:00:${String(t).padStart(2, '0')}Z`,
    advance: () => {
      t += 1;
    },
  };
}

/**
 * The reference server of the tests: holds rows by table/id, answers pushes by the rules of plan/02-specs/desktop-offline.md:
 * a replay of an idempotency key returns the stored answer without applying again; an upsert/delete whose base_version differs from
 * the row's current version is a conflict; a create (base null) of an existing id is a conflict.
 */
export class ReferenceServer {
  rows = new Map<string, WireRow>();
  /** The change feed: one pointer per write, like sync_changes on the real server. */
  feed: { seq: number; table: string; id: string; op: 'upsert' | 'delete' }[] = [];
  /** Decisions a person took on conflicts, delivered with the next pull. */
  resolutions: PulledResolution[] = [];
  /** What the real server adds to both answers (its Laravel Clock, UTC); undefined = an older server that sends none. */
  serverTime: string | undefined;
  private answers = new Map<string, PushResponse['results'][number]>();
  applyCount = 0;

  constructor(public tenant = TENANT) {}

  load(rows: Rows): void {
    for (const [t, list] of Object.entries(rows)) {
      for (const r of list) {
        this.rows.set(`${t}/${String(r.id)}`, r);
      }
    }
  }

  snapshot(meta: Partial<Snapshot['meta']> = {}): Snapshot {
    const rows: Rows = {};
    for (const [k, r] of this.rows) {
      (rows[k.split('/')[0] as string] ??= []).push(r);
    }
    return snapshotOf(rows, meta, this.tenant);
  }

  /** A change made on the server (another user/device). */
  edit(table: string, id: string, patch: Partial<WireRow>): void {
    this.rows.set(`${table}/${id}`, { ...(this.rows.get(`${table}/${id}`) as WireRow), ...patch } as WireRow);
    this.note(table, id, 'upsert');
  }

  remove(table: string, id: string): void {
    this.rows.delete(`${table}/${id}`);
    this.note(table, id, 'delete');
  }

  private note(table: string, id: string, op: 'upsert' | 'delete'): void {
    this.feed.push({ seq: this.feed.length + 1, table, id, op });
  }

  /** GET /api/sync/pull?since= : the latest change per record after `since`, read as the row is now. */
  pull(since: number, pageSize = 500): ChangesPage {
    const after = this.feed.filter((f) => f.seq > since);
    const page = after.slice(0, pageSize);
    const latest = new Map<string, (typeof page)[number]>();
    for (const f of page) {
      latest.set(`${f.table}/${f.id}`, f);
    }
    const changes = [...latest.values()].map((f): PulledChange => {
      const row = this.rows.get(`${f.table}/${f.id}`);
      return row === undefined ? { seq: f.seq, table: f.table, record_id: f.id, op: 'delete' } : { seq: f.seq, table: f.table, record_id: f.id, op: 'upsert', row, version: recordVersion(row) };
    }).sort((a, b) => a.seq - b.seq);
    return { since, cursor: page.at(-1)?.seq ?? since, has_more: after.length > pageSize, schema_version: MIRROR_SCHEMA.schemaVersion, changes, resolutions: this.resolutions.splice(0), ...(this.serverTime === undefined ? {} : { server_time: this.serverTime }) };
  }

  versionOf(table: string, id: string): string | null {
    const r = this.rows.get(`${table}/${id}`);
    return r === undefined ? null : recordVersion(r);
  }

  push(batch: PushBatch): PushResponse {
    const results = batch.items.map((item) => {
      const replay = this.answers.get(item.idempotency_key);
      if (replay !== undefined) {
        return { ...replay, status: 'duplicate' as const, original_status: replay.status as 'applied' | 'conflict' | 'rejected' };
      }
      const key = `${item.table}/${item.record_id}`;
      const current = this.rows.get(key);
      const currentVersion = current === undefined ? null : recordVersion(current);
      let answer: PushResponse['results'][number];
      if (currentVersion !== item.base_version) {
        answer = { idempotency_key: item.idempotency_key, status: 'conflict', server_row: current ?? null, server_version: currentVersion ?? undefined, message: 'record changed on the server' };
      } else if (item.op === 'delete') {
        this.rows.delete(key);
        this.note(item.table, item.record_id, 'delete');
        this.applyCount += 1;
        answer = { idempotency_key: item.idempotency_key, status: 'applied', server_version: 'deleted' };
      } else {
        this.rows.set(key, item.payload as WireRow);
        this.note(item.table, item.record_id, 'upsert');
        this.applyCount += 1;
        answer = { idempotency_key: item.idempotency_key, status: 'applied', server_version: recordVersion(item.payload as WireRow) };
      }
      this.answers.set(item.idempotency_key, answer);
      return answer;
    });
    return { results, ...(this.serverTime === undefined ? {} : { server_time: this.serverTime }) };
  }
}
