/**
 * Safety around the local SQLite mirror when the app is updated (V-06). Pure decisions plus one backup helper.
 *  - Schema guard: a database written by a NEWER app than this one is never opened (we cannot know what changed); an OLDER one needs a migration
 *    (none exists yet, so openDatabase still refuses it, as before).
 *  - Outbox: unsynced entries (`status = 'pending'`) live in the database file, which an update never touches; the user is still warned and must
 *    acknowledge before installing, because a failed install is exactly when you want them pushed first.
 *  - Backup: `VACUUM INTO` writes a consistent copy of the whole file (outbox included), never overwriting an existing file.
 */
import { existsSync } from 'node:fs';
import { UpdateError } from './manifest';

export type SchemaCompat = 'ok' | 'database_newer' | 'database_older';

export function checkSchemaCompat(databaseVersion: number, appSupportedVersion: number): SchemaCompat {
  if (databaseVersion === appSupportedVersion) {
    return 'ok';
  }
  return databaseVersion > appSupportedVersion ? 'database_newer' : 'database_older';
}

/** True when the update may change the mirror schema: it says so, or it does not say (unknown = assume yes). */
export function needsBackup(manifestSchemaVersion: number | null, currentSchemaVersion: number): boolean {
  return manifestSchemaVersion === null || manifestSchemaVersion !== currentSchemaVersion;
}

export interface OutboxAssessment {
  pending: number;
  warn: boolean;
}

export function assessOutbox(pending: number): OutboxAssessment {
  return { pending, warn: pending > 0 };
}

/** Install is allowed with an empty outbox, or once the user has acknowledged the warning. */
export function outboxGate(pending: number, acknowledged: boolean): void {
  if (assessOutbox(pending).warn && !acknowledged) {
    throw new UpdateError('outbox_not_empty', String(pending));
  }
}

export interface BackupSource {
  exec(sql: string): unknown;
}

/** `<db>.pre-update-<from>-to-<to>.bak`, or with `-2`, `-3`... when taken before. Returns the path written. */
export function backupDatabase(db: BackupSource, dbPath: string, fromVersion: string, toVersion: string): string {
  const base = `${dbPath}.pre-update-${fromVersion}-to-${toVersion}`;
  let target = `${base}.bak`;
  for (let n = 2; existsSync(target); n += 1) {
    target = `${base}-${n}.bak`;
  }
  db.exec(`VACUUM INTO '${target.replace(/'/g, "''")}'`);
  return target;
}
