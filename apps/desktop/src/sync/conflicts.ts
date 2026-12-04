/**
 * Conflicts are shown, never silently resolved (D-08). `resolveConflict` is only ever called from an explicit user decision:
 *  - keep_server: the local row is replaced by the server's row (or removed when the server deleted it); the entry is `superseded`;
 *  - keep_local: the local change is queued again on top of the server's version (new base_version), as a new pending entry.
 */
import { transaction, type Db } from '../db/database';
import { quote, tableOf, toSql, type WireRow } from '../db/mirror';
import { deviceId, idempotencyKey, saveRecord } from './outbox';
import type { ConflictRecord, PulledResolution } from './types';
import { recordVersion } from './version';

const parse = (v: unknown): WireRow | null => (v === null ? null : (JSON.parse(v as string) as WireRow));

function conflictOf(row: Record<string, unknown>): ConflictRecord {
  return { ...(row as unknown as ConflictRecord), local_payload: parse(row.local_payload), server_row: parse(row.server_row) };
}

export function openConflicts(db: Db): ConflictRecord[] {
  return (db.prepare('SELECT * FROM conflicts WHERE resolution IS NULL ORDER BY id').all() as Record<string, unknown>[]).map(conflictOf);
}

export function resolveConflict(db: Db, id: number, choice: 'keep_server' | 'keep_local', now: string): void {
  const raw = db.prepare('SELECT * FROM conflicts WHERE id = ? AND resolution IS NULL').get(id) as Record<string, unknown> | undefined;
  if (raw === undefined) {
    throw new Error(`no open conflict ${id}`);
  }
  const c = conflictOf(raw);
  transaction(db, () => {
    // every entry of this record that was parked as `conflict` is settled together
    db.prepare("UPDATE outbox SET status = 'superseded' WHERE table_name = ? AND record_id = ? AND status = 'conflict'").run(c.table_name, c.record_id);
    if (choice === 'keep_server') {
      db.prepare("INSERT INTO sync_meta (key, value) VALUES ('pulling', '1') ON CONFLICT (key) DO UPDATE SET value = '1'").run();
      try {
        if (c.server_row === null) {
          db.prepare(`DELETE FROM ${quote(c.table_name)} WHERE id = ?`).run(c.record_id);
          db.prepare('DELETE FROM sync_base WHERE table_name = ? AND record_id = ?').run(c.table_name, c.record_id);
        } else {
          const columns = tableOf(c.table_name).columns.map((col) => col.name);
          db.prepare(
            `INSERT INTO ${quote(c.table_name)} (${columns.map(quote).join(', ')}) VALUES (${columns.map((n) => `:${n}`).join(', ')}) ON CONFLICT (id) DO UPDATE SET ${columns.filter((n) => n !== 'id').map((n) => `${quote(n)} = excluded.${quote(n)}`).join(', ')}`,
          ).run(toSql(c.table_name, c.server_row));
          db.prepare('INSERT INTO sync_base (table_name, record_id, version) VALUES (?, ?, ?) ON CONFLICT (table_name, record_id) DO UPDATE SET version = excluded.version').run(c.table_name, c.record_id, c.server_version ?? recordVersion(c.server_row));
        }
      } finally {
        db.prepare("UPDATE sync_meta SET value = '0' WHERE key = 'pulling'").run();
      }
    } else {
      // rebase the local change on the server's version, then queue it again
      if (c.server_row !== null) {
        db.prepare('INSERT INTO sync_base (table_name, record_id, version) VALUES (?, ?, ?) ON CONFLICT (table_name, record_id) DO UPDATE SET version = excluded.version').run(c.table_name, c.record_id, c.server_version ?? recordVersion(c.server_row));
      } else {
        db.prepare('DELETE FROM sync_base WHERE table_name = ? AND record_id = ?').run(c.table_name, c.record_id);
      }
      if (c.local_payload === null) {
        if (c.server_row !== null) {
          // the local change was a delete: delete again on top of the server's version
          db.prepare("INSERT INTO outbox (idempotency_key, table_name, record_id, op, payload, base_version, created_at) VALUES (?, ?, ?, 'delete', NULL, ?, ?)").run(
            idempotencyKey(deviceId(db), c.table_name, c.record_id, 'delete', c.server_version ?? null, null), c.table_name, c.record_id, c.server_version ?? null, now,
          );
        }
      } else {
        saveRecord(db, c.table_name, c.local_payload, now);
      }
    }
    db.prepare('UPDATE conflicts SET resolution = ?, resolved_at = ? WHERE id = ?').run(choice, now, id);
  });
}

export interface SettleReport {
  settled: number;
  /** Decisions for conflicts that are no longer open here (already decided on this device, or not known to it). */
  ignored: number;
}

/**
 * The server's person decided a conflict this device raised (a pulled resolution). Only the bookkeeping is settled here: the decision's effect on
 * the data arrives as ordinary pulled rows, which the pull applies before this runs. keep_server marks the entries `superseded`; keep_local and
 * merge (the server applied them) mark them `applied`. The local conflict row closes as keep_server or keep_local (a merge is recorded as keep_local:
 * the local table only knows two outcomes; the server holds the merged values).
 */
export function settleFromServer(db: Db, resolutions: readonly PulledResolution[], now: string): SettleReport {
  const report: SettleReport = { settled: 0, ignored: 0 };
  transaction(db, () => {
    for (const resolution of resolutions) {
      let touched = 0;
      for (const key of resolution.idempotency_keys) {
        const entry = db.prepare("SELECT seq FROM outbox WHERE idempotency_key = ? AND status = 'conflict'").get(key) as { seq: number } | undefined;
        if (entry === undefined) {
          continue;
        }
        db.prepare('UPDATE outbox SET status = ? WHERE seq = ?').run(resolution.decision === 'keep_server' ? 'superseded' : 'applied', entry.seq);
        const closed = db.prepare('UPDATE conflicts SET resolution = ?, resolved_at = ? WHERE outbox_seq = ? AND resolution IS NULL').run(resolution.decision === 'keep_server' ? 'keep_server' : 'keep_local', now, entry.seq);
        touched += Number(closed.changes);
      }
      report[touched > 0 ? 'settled' : 'ignored'] += 1;
    }
  });
  return report;
}
