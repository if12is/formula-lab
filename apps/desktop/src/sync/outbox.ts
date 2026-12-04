/**
 * The local change log (outbox) and the push side of sync (D-08).
 *
 *  - Every local edit of a mutable table writes the row AND one outbox entry in the same transaction.
 *  - idempotency_key = SHA-256 of {device, table, record, op, base_version, payload}: the same change always has the same key
 *    (a retry can never apply twice), and a different payload has a different one. Editing a record again while its entry is still
 *    `pending` rewrites that entry (A, B, A leaves one entry holding A), so a stale intermediate state is never sent.
 *  - base_version is the server version token the record had at the last pull (null for a record created locally): the server
 *    compares it with its current token and answers `conflict` when they differ. Nothing here resolves a conflict.
 *  - Nothing talks to a network. buildPushBatch() returns data; the caller (a user action) hands it to a transport.
 */
import { canonicalJson, sha256Hex } from '@fl/engine';
import { getMeta, transaction, type Db } from '../db/database';
import { quote, tableOf, toSql, toWire, type WireRow } from '../db/mirror';
import type { OutboxEntry, PushBatch, PushItemResult } from './types';

export class OutboxError extends Error {
  constructor(public readonly code: string, detail = '') {
    super(detail === '' ? code : `${code}: ${detail}`);
    this.name = 'OutboxError';
  }
}

export function deviceId(db: Db): string {
  const id = getMeta(db, 'device_id');
  if (id === null) {
    throw new OutboxError('no_device_id', 'call ensureDeviceId first');
  }
  return id;
}

export function ensureDeviceId(db: Db, make: () => string): string {
  const existing = getMeta(db, 'device_id');
  if (existing !== null) {
    return existing;
  }
  const id = make();
  db.prepare('INSERT INTO sync_meta (key, value) VALUES (?, ?)').run('device_id', id);
  return id;
}

export function idempotencyKey(device: string, table: string, recordId: string, op: 'upsert' | 'delete', baseVersion: string | null, payload: WireRow | null): string {
  const normal = payload === null ? null : Object.fromEntries(Object.entries(payload).map(([k, v]) => [k, typeof v === 'number' ? String(v) : v]));
  return sha256Hex(canonicalJson({ device, table, record: recordId, op, base: baseVersion, payload: normal }));
}

const baseVersionOf = (db: Db, table: string, id: string): string | null =>
  (db.prepare('SELECT version FROM sync_base WHERE table_name = ? AND record_id = ?').get(table, id) as { version: string } | undefined)?.version ?? null;

function rowOf(entry: Record<string, unknown>): OutboxEntry {
  return { ...(entry as unknown as OutboxEntry), payload: entry.payload === null ? null : (JSON.parse(entry.payload as string) as WireRow) };
}

function assertMutable(table: string): void {
  if (!tableOf(table).mutable) {
    throw new OutboxError('table_not_editable_offline', table);
  }
}

function enqueue(db: Db, table: string, id: string, op: 'upsert' | 'delete', payload: WireRow | null, now: string): void {
  const device = deviceId(db);
  const base = baseVersionOf(db, table, id);
  const key = idempotencyKey(device, table, id, op, base, payload);
  const pending = db.prepare("SELECT seq FROM outbox WHERE table_name = ? AND record_id = ? AND status = 'pending' ORDER BY seq").all(table, id) as { seq: number }[];
  const body = payload === null ? null : JSON.stringify(payload);
  if (pending.length === 0) {
    db.prepare('INSERT INTO outbox (idempotency_key, table_name, record_id, op, payload, base_version, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)').run(key, table, id, op, body, base, now);
    return;
  }
  // a record created locally and deleted before it was ever pushed leaves nothing to send
  const first = db.prepare('SELECT base_version FROM outbox WHERE seq = ?').get((pending[0] as { seq: number }).seq) as { base_version: string | null };
  if (op === 'delete' && first.base_version === null) {
    db.prepare("DELETE FROM outbox WHERE table_name = ? AND record_id = ? AND status = 'pending'").run(table, id);
    return;
  }
  const keep = (pending[0] as { seq: number }).seq;
  for (const extra of pending.slice(1)) {
    db.prepare('DELETE FROM outbox WHERE seq = ?').run(extra.seq);
  }
  db.prepare('UPDATE outbox SET idempotency_key = ?, op = ?, payload = ?, created_at = ? WHERE seq = ?').run(key, op, body, now, keep);
}

/** Writes a record locally and queues it. `row` is validated against the mirror schema. */
export function saveRecord(db: Db, table: string, row: WireRow, now: string): void {
  assertMutable(table);
  const params = toSql(table, row);
  const columns = tableOf(table).columns.map((c) => c.name);
  transaction(db, () => {
    db.prepare(
      `INSERT INTO ${quote(table)} (${columns.map(quote).join(', ')}) VALUES (${columns.map((c) => `:${c}`).join(', ')}) ON CONFLICT (id) DO UPDATE SET ${columns.filter((c) => c !== 'id').map((c) => `${quote(c)} = excluded.${quote(c)}`).join(', ')}`,
    ).run(params);
    enqueue(db, table, row.id as string, 'upsert', toWire(table, params), now);
  });
}

export function deleteRecord(db: Db, table: string, id: string, now: string): void {
  assertMutable(table);
  transaction(db, () => {
    db.prepare(`DELETE FROM ${quote(table)} WHERE id = ?`).run(id);
    enqueue(db, table, id, 'delete', null, now);
  });
}

export function pendingEntries(db: Db): OutboxEntry[] {
  return (db.prepare("SELECT * FROM outbox WHERE status = 'pending' ORDER BY seq").all() as Record<string, unknown>[]).map(rowOf);
}

export function allEntries(db: Db): OutboxEntry[] {
  return (db.prepare('SELECT * FROM outbox ORDER BY seq').all() as Record<string, unknown>[]).map(rowOf);
}

/**
 * The unit the server applies atomically: a formula with its versions and lines, or one price. A batch must never cut a unit in two (the
 * server would see a version without its lines), so entries are batched by unit.
 */
function unitOf(db: Db, e: OutboxEntry): string {
  const payload = e.payload;
  if (e.table_name === 'formulas') {
    return `formula:${e.record_id}`;
  }
  if (e.table_name === 'formula_versions' && payload !== null) {
    return `formula:${String(payload.formula_id)}`;
  }
  if (e.table_name === 'formula_lines' && payload !== null) {
    const version = String(payload.formula_version_id);
    const parent = db.prepare('SELECT formula_id FROM formula_versions WHERE id = ?').get(version) as { formula_id: string } | undefined;
    return `formula:${parent?.formula_id ?? version}`;
  }
  return `${e.table_name}:${e.record_id}`;
}

/**
 * Pending changes as a push batch, oldest first, whole units only: it holds at most `limit` entries unless a single unit is larger than that
 * (then that unit goes alone). Null when there is nothing to send.
 */
export function buildPushBatch(db: Db, limit = 100): PushBatch | null {
  const units = new Map<string, OutboxEntry[]>();
  for (const e of pendingEntries(db)) {
    const key = unitOf(db, e);
    units.set(key, [...(units.get(key) ?? []), e]);
  }
  const entries: OutboxEntry[] = [];
  for (const unit of units.values()) {
    if (entries.length > 0 && entries.length + unit.length > limit) {
      break;
    }
    entries.push(...unit);
  }
  if (entries.length === 0) {
    return null;
  }
  const tenant = getMeta(db, 'tenant_id');
  if (tenant === null) {
    throw new OutboxError('no_tenant', 'pull a snapshot first');
  }
  const items = entries.map((e) => ({ idempotency_key: e.idempotency_key, table: e.table_name, record_id: e.record_id, op: e.op, payload: e.payload, base_version: e.base_version }));
  const batchKey = sha256Hex(canonicalJson(items.map((i) => ({ ...i, payload: i.payload === null ? null : Object.fromEntries(Object.entries(i.payload).map(([k, v]) => [k, typeof v === 'number' ? String(v) : v])) }))));
  return { device_id: deviceId(db), tenant_id: tenant, batch_key: batchKey, items };
}

export interface ApplyReport {
  applied: number;
  conflicts: number;
  rejected: number;
  unknown: number;
}

/** Records the server's answer. `applied` advances the record's base; `conflict` opens a conflict and changes nothing else. */
export function applyPushResults(db: Db, results: readonly PushItemResult[], now: string): ApplyReport {
  const report: ApplyReport = { applied: 0, conflicts: 0, rejected: 0, unknown: 0 };
  transaction(db, () => {
    for (const answer of results) {
      // a duplicate carries no news: it is the first answer again, so it is handled as that answer
      const result: PushItemResult = answer.status === 'duplicate' ? { ...answer, status: answer.original_status ?? 'rejected' } : answer;
      const entry = db.prepare("SELECT * FROM outbox WHERE idempotency_key = ? AND status = 'pending'").get(result.idempotency_key) as Record<string, unknown> | undefined;
      if (entry === undefined) {
        report.unknown += 1; // already answered (a replay) or rewritten since it was sent
        continue;
      }
      const e = rowOf(entry);
      if (result.status === 'applied') {
        if (result.server_version === undefined && e.op !== 'delete') {
          throw new OutboxError('applied_without_version', e.idempotency_key);
        }
        db.prepare("UPDATE outbox SET status = 'applied' WHERE seq = ?").run(e.seq);
        if (e.op === 'delete') {
          db.prepare('DELETE FROM sync_base WHERE table_name = ? AND record_id = ?').run(e.table_name, e.record_id);
        } else {
          db.prepare('INSERT INTO sync_base (table_name, record_id, version) VALUES (?, ?, ?) ON CONFLICT (table_name, record_id) DO UPDATE SET version = excluded.version').run(e.table_name, e.record_id, result.server_version as string);
        }
        report.applied += 1;
      } else if (result.status === 'conflict') {
        db.prepare("UPDATE outbox SET status = 'conflict', message = ? WHERE seq = ?").run(result.message ?? null, e.seq);
        const serverRow = result.server_row ?? null;
        db.prepare('INSERT INTO conflicts (outbox_seq, table_name, record_id, local_payload, server_row, server_version, detected_at) VALUES (?, ?, ?, ?, ?, ?, ?)').run(
          e.seq, e.table_name, e.record_id, e.payload === null ? null : JSON.stringify(e.payload), serverRow === null ? null : JSON.stringify(serverRow), result.server_version ?? null, now,
        );
        report.conflicts += 1;
      } else {
        db.prepare("UPDATE outbox SET status = 'rejected', message = ? WHERE seq = ?").run(result.message ?? null, e.seq);
        report.rejected += 1;
      }
    }
  });
  return report;
}
