/**
 * Pull (D-08): apply a full server snapshot to the local mirror.
 *
 * Rules (the conflict rules of plan/02-specs/desktop-offline.md):
 *  - a record with NO pending local change takes the server's row, and its version token becomes the new base;
 *  - a record WITH a pending local change whose base equals the server's version keeps the local edit (the server did not move);
 *  - a record WITH a pending local change whose base differs (the server changed, or deleted it, meanwhile) is a CONFLICT:
 *    nothing is overwritten, the pending entries are marked `conflict` and a row in `conflicts` shows both sides;
 *  - a record that was pulled before and is absent now is deleted locally unless it has a pending change (then a conflict);
 *  - the snapshot is verified first: every row's version token is recomputed and the snapshot id too. Any mismatch rejects the whole file.
 */
import { MIRROR_SCHEMA, MIRROR_TABLES, quote, tableOf, toSql, toWire, type WireRow } from '../db/mirror';
import { getMeta, setMeta, transaction, type Db } from '../db/database';
import { SNAPSHOT_FORMAT, SNAPSHOT_VERSION, type Snapshot } from './types';
import { snapshotId } from './snapshot-id';
import { recordVersion } from './version';

export class SnapshotError extends Error {
  constructor(public readonly code: string, detail = '') {
    super(detail === '' ? code : `${code}: ${detail}`);
    this.name = 'SnapshotError';
  }
}

export interface PullReport {
  snapshotId: string;
  inserted: number;
  updated: number;
  unchanged: number;
  deleted: number;
  keptLocal: number;
  conflicts: number;
}

/** Throws SnapshotError when the file is not a snapshot this app can apply. Does not touch the database. */
export function verifySnapshot(s: unknown): asserts s is Snapshot {
  const snap = s as Partial<Snapshot> | null;
  if (typeof snap !== 'object' || snap === null || snap.format !== SNAPSHOT_FORMAT) {
    throw new SnapshotError('not_a_snapshot');
  }
  if (snap.version !== SNAPSHOT_VERSION) {
    throw new SnapshotError('unsupported_snapshot_version', String(snap.version));
  }
  if (snap.schema_version !== MIRROR_SCHEMA.schemaVersion) {
    throw new SnapshotError('schema_version_mismatch', `${String(snap.schema_version)} != ${MIRROR_SCHEMA.schemaVersion}`);
  }
  if (typeof snap.tenant_id !== 'string' || snap.tenant_id === '' || typeof snap.tables !== 'object' || snap.tables === null || typeof snap.meta !== 'object' || snap.meta === null) {
    throw new SnapshotError('malformed_snapshot');
  }
  for (const name of Object.keys(snap.tables)) {
    if (!MIRROR_TABLES.includes(name)) {
      throw new SnapshotError('unknown_table', name);
    }
  }
  for (const name of MIRROR_TABLES) {
    const rows = snap.tables[name];
    if (!Array.isArray(rows)) {
      throw new SnapshotError('missing_table', name);
    }
    for (const entry of rows) {
      const id = (entry.row as WireRow | undefined)?.id;
      if (typeof id !== 'string' || recordVersion(entry.row) !== entry.version) {
        throw new SnapshotError('version_mismatch', `${name}/${String(id)}`);
      }
      toSql(name, entry.row); // type and nullability check against the mirror schema
    }
  }
  if (snapshotId(snap as Snapshot) !== snap.snapshot_id) {
    throw new SnapshotError('snapshot_id_mismatch');
  }
}

interface Pending {
  seq: number;
  payload: string | null;
}

export function applyPull(db: Db, snapshot: unknown, now: string): PullReport {
  verifySnapshot(snapshot);
  const snap = snapshot as Snapshot;
  const knownTenant = getMeta(db, 'tenant_id');
  if (knownTenant !== null && knownTenant !== snap.tenant_id) {
    throw new SnapshotError('tenant_mismatch', 'this database belongs to another tenant');
  }

  const report: PullReport = { snapshotId: snap.snapshot_id, inserted: 0, updated: 0, unchanged: 0, deleted: 0, keptLocal: 0, conflicts: 0 };

  const pendingOf = (table: string, id: string): Pending[] =>
    db.prepare("SELECT seq, payload FROM outbox WHERE table_name = ? AND record_id = ? AND status = 'pending' ORDER BY seq").all(table, id) as unknown as Pending[];
  const baseOf = (table: string, id: string): string | undefined =>
    (db.prepare('SELECT version FROM sync_base WHERE table_name = ? AND record_id = ?').get(table, id) as { version: string } | undefined)?.version;
  const localRow = (table: string, id: string): Record<string, unknown> | undefined =>
    db.prepare(`SELECT * FROM ${quote(table)} WHERE id = ?`).get(id) as Record<string, unknown> | undefined;

  const raiseConflict = (table: string, id: string, pending: Pending[], serverRow: WireRow | null, serverVersion: string | null): void => {
    const last = pending[pending.length - 1] as Pending;
    for (const p of pending) {
      db.prepare("UPDATE outbox SET status = 'conflict' WHERE seq = ?").run(p.seq);
    }
    db.prepare('INSERT INTO conflicts (outbox_seq, table_name, record_id, local_payload, server_row, server_version, detected_at) VALUES (?, ?, ?, ?, ?, ?, ?)').run(
      last.seq, table, id, last.payload, serverRow === null ? null : JSON.stringify(serverRow), serverVersion, now,
    );
    report.conflicts += 1;
  };

  db.exec('PRAGMA foreign_keys = OFF');
  try {
    transaction(db, () => {
      setMeta(db, 'pulling', '1');
      const seen = new Set<string>();

      for (const table of MIRROR_TABLES) {
        const columns = tableOf(table).columns.map((c) => c.name);
        const insert = db.prepare(
          `INSERT INTO ${quote(table)} (${columns.map(quote).join(', ')}) VALUES (${columns.map((c) => `:${c}`).join(', ')}) ON CONFLICT (id) DO UPDATE SET ${columns.filter((c) => c !== 'id').map((c) => `${quote(c)} = excluded.${quote(c)}`).join(', ')}`,
        );
        for (const { row, version } of snap.tables[table] as Snapshot['tables'][string]) {
          const id = row.id as string;
          seen.add(`${table}:${id}`);
          const pending = pendingOf(table, id);
          const base = baseOf(table, id);
          if (pending.length > 0) {
            if (base === version) {
              report.keptLocal += 1;
            } else {
              raiseConflict(table, id, pending, row, version);
            }
            continue;
          }
          const existing = localRow(table, id);
          if (existing !== undefined && base === version && recordVersion(toWire(table, existing)) === version) {
            report.unchanged += 1;
            continue;
          }
          insert.run(toSql(table, row));
          db.prepare('INSERT INTO sync_base (table_name, record_id, version) VALUES (?, ?, ?) ON CONFLICT (table_name, record_id) DO UPDATE SET version = excluded.version').run(table, id, version);
          report[existing === undefined ? 'inserted' : 'updated'] += 1;
        }
      }

      // pulled before, gone from the server now
      for (const table of [...MIRROR_TABLES].reverse()) {
        const known = db.prepare('SELECT record_id FROM sync_base WHERE table_name = ?').all(table) as { record_id: string }[];
        for (const { record_id: id } of known) {
          if (seen.has(`${table}:${id}`)) {
            continue;
          }
          const pending = pendingOf(table, id);
          if (pending.length > 0) {
            raiseConflict(table, id, pending, null, null);
            continue;
          }
          db.prepare(`DELETE FROM ${quote(table)} WHERE id = ?`).run(id);
          db.prepare('DELETE FROM sync_base WHERE table_name = ? AND record_id = ?').run(table, id);
          report.deleted += 1;
        }
      }

      const orphans = db.prepare('PRAGMA foreign_key_check').all();
      if (orphans.length > 0) {
        throw new SnapshotError('would_orphan_local_changes', 'resolve the pending changes first');
      }

      setMeta(db, 'pulling', '0');
      setMeta(db, 'tenant_id', snap.tenant_id);
      setMeta(db, 'snapshot_id', snap.snapshot_id);
      setMeta(db, 'pulled_at', now);
      setMeta(db, 'dataset_version', snap.meta.dataset_version);
      setMeta(db, 'base_currency', snap.meta.base_currency);
      setMeta(db, 'supported_currencies', JSON.stringify(snap.meta.supported_currencies));
    });
  } finally {
    db.exec('PRAGMA foreign_keys = ON');
    // a failed pull rolled back (including the flag); make sure it can never stay on
    db.prepare("UPDATE sync_meta SET value = '0' WHERE key = 'pulling'").run();
  }
  return report;
}
