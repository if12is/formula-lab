/**
 * The local SQLite file (node:sqlite, built into Node 22+ and into Electron's Node: no native module to rebuild).
 * Opens a database, creates the mirror tables (generated from db/mirror-schema.json) and the desktop-only sync tables, and
 * installs the local guards that repeat the server's rules (an approved version is immutable).
 */
import { randomUUID } from 'node:crypto';
import { DatabaseSync } from 'node:sqlite';
import { MIRROR_SCHEMA, mirrorDdl } from './mirror';

export type Db = DatabaseSync;

/** Local-only tables. Not part of the mirror: they never exist in PostgreSQL. */
export const SYNC_DDL: string[] = [
  `CREATE TABLE sync_meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)`,
  // the server version token each mirrored record had when it was last pulled/applied (conflict detection base)
  `CREATE TABLE sync_base (table_name TEXT NOT NULL, record_id TEXT NOT NULL, version TEXT NOT NULL, PRIMARY KEY (table_name, record_id))`,
  // local change log. idempotency_key is unique: a retry of the same change can never create a second entry
  `CREATE TABLE outbox (
    seq INTEGER PRIMARY KEY AUTOINCREMENT,
    idempotency_key TEXT NOT NULL UNIQUE,
    table_name TEXT NOT NULL,
    record_id TEXT NOT NULL,
    op TEXT NOT NULL CHECK (op IN ('upsert', 'delete')),
    payload TEXT,
    base_version TEXT,
    created_at TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'applied', 'conflict', 'rejected', 'superseded')),
    message TEXT
  )`,
  `CREATE INDEX outbox_record ON outbox (table_name, record_id, status)`,
  // a conflict is kept until a person decides; nothing is overwritten meanwhile
  `CREATE TABLE conflicts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    outbox_seq INTEGER NOT NULL REFERENCES outbox (seq),
    table_name TEXT NOT NULL,
    record_id TEXT NOT NULL,
    local_payload TEXT,
    server_row TEXT,
    server_version TEXT,
    detected_at TEXT NOT NULL,
    resolution TEXT CHECK (resolution IN ('keep_server', 'keep_local')),
    resolved_at TEXT
  )`,
  // Mirrors fl_guard_approved_version / fl_guard_approved_lines of PostgreSQL. Only a pull (which applies what the server already
  // holds) sets sync_meta.pulling = '1' for the length of its transaction; no other code path does.
  `CREATE TRIGGER formula_versions_approved_guard_upd BEFORE UPDATE ON formula_versions
   WHEN OLD.status = 'approved' AND (SELECT value FROM sync_meta WHERE key = 'pulling') IS NOT '1'
   BEGIN SELECT RAISE(ABORT, 'approved_version_immutable'); END`,
  `CREATE TRIGGER formula_versions_approved_guard_del BEFORE DELETE ON formula_versions
   WHEN OLD.status = 'approved' AND (SELECT value FROM sync_meta WHERE key = 'pulling') IS NOT '1'
   BEGIN SELECT RAISE(ABORT, 'approved_version_immutable'); END`,
  `CREATE TRIGGER formula_lines_approved_guard_upd BEFORE UPDATE ON formula_lines
   WHEN (SELECT value FROM sync_meta WHERE key = 'pulling') IS NOT '1'
     AND (EXISTS (SELECT 1 FROM formula_versions WHERE id = OLD.formula_version_id AND status = 'approved')
       OR EXISTS (SELECT 1 FROM formula_versions WHERE id = NEW.formula_version_id AND status = 'approved'))
   BEGIN SELECT RAISE(ABORT, 'approved_version_immutable'); END`,
  `CREATE TRIGGER formula_lines_approved_guard_del BEFORE DELETE ON formula_lines
   WHEN (SELECT value FROM sync_meta WHERE key = 'pulling') IS NOT '1'
     AND EXISTS (SELECT 1 FROM formula_versions WHERE id = OLD.formula_version_id AND status = 'approved')
   BEGIN SELECT RAISE(ABORT, 'approved_version_immutable'); END`,
  `CREATE TRIGGER formula_lines_approved_guard_ins BEFORE INSERT ON formula_lines
   WHEN (SELECT value FROM sync_meta WHERE key = 'pulling') IS NOT '1'
     AND EXISTS (SELECT 1 FROM formula_versions WHERE id = NEW.formula_version_id AND status = 'approved')
   BEGIN SELECT RAISE(ABORT, 'approved_version_immutable'); END`,
];

/** Opens (and creates, when empty) the local database. `:memory:` is allowed. */
export function openDatabase(path: string): Db {
  const db = new DatabaseSync(path);
  db.exec('PRAGMA foreign_keys = ON');
  const existing = db.prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'sync_meta'").get();
  if (existing === undefined) {
    db.exec('BEGIN');
    try {
      for (const statement of [...mirrorDdl(), ...SYNC_DDL]) {
        db.exec(statement);
      }
      db.prepare('INSERT INTO sync_meta (key, value) VALUES (?, ?)').run('schema_version', String(MIRROR_SCHEMA.schemaVersion));
      // the identity of this install, used in idempotency keys; created once, never changes (not an engine value, so randomness is fine)
      db.prepare('INSERT INTO sync_meta (key, value) VALUES (?, ?)').run('device_id', randomUUID());
      db.exec('COMMIT');
    } catch (error) {
      db.exec('ROLLBACK');
      throw error;
    }
  } else {
    const row = db.prepare("SELECT value FROM sync_meta WHERE key = 'schema_version'").get() as { value: string } | undefined;
    if (row !== undefined && Number(row.value) > MIRROR_SCHEMA.schemaVersion) {
      // written by a newer app: never open it (we cannot know what changed); the update flow's schema guard says the same before install
      throw new Error(`schema_newer_than_supported: local database schema ${row.value} is newer than this app's ${MIRROR_SCHEMA.schemaVersion}`);
    }
    if (row?.value !== String(MIRROR_SCHEMA.schemaVersion)) {
      throw new Error(`local database schema version ${row?.value ?? '?'} differs from the app's ${MIRROR_SCHEMA.schemaVersion}: a migration is needed (not in the first slice)`);
    }
  }
  return db;
}

export function getMeta(db: Db, key: string): string | null {
  const row = db.prepare('SELECT value FROM sync_meta WHERE key = ?').get(key) as { value: string } | undefined;
  return row?.value ?? null;
}

export function setMeta(db: Db, key: string, value: string): void {
  db.prepare('INSERT INTO sync_meta (key, value) VALUES (?, ?) ON CONFLICT (key) DO UPDATE SET value = excluded.value').run(key, value);
}

/** Runs `fn` in one transaction; inside another one it becomes a savepoint, so it nests. */
export function transaction<T>(db: Db, fn: () => T): T {
  const nested = db.isTransaction;
  const savepoint = `sp_${depth}`;
  db.exec(nested ? `SAVEPOINT ${savepoint}` : 'BEGIN');
  depth += 1;
  try {
    const result = fn();
    db.exec(nested ? `RELEASE ${savepoint}` : 'COMMIT');
    return result;
  } catch (error) {
    db.exec(nested ? `ROLLBACK TO ${savepoint}; RELEASE ${savepoint}` : 'ROLLBACK');
    throw error;
  } finally {
    depth -= 1;
  }
}

let depth = 0;
