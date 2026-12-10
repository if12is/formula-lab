import type { WireRow } from '../db/mirror';

export const SNAPSHOT_FORMAT = 'fl-desktop-snapshot';
export const SNAPSHOT_VERSION = 1;

/** One server row with its version token (see version.ts). */
export interface SnapshotRow {
  row: WireRow;
  version: string;
}

/**
 * A FULL pull of one tenant's mirrored subset (the first slice has no incremental pull). Produced by
 * `php artisan desktop:export` (apps/api App\Actions\Desktop\BuildDesktopSnapshotAction) and read from a file the user chose.
 */
export interface Snapshot {
  format: typeof SNAPSHOT_FORMAT;
  version: typeof SNAPSHOT_VERSION;
  schema_version: number;
  tenant_id: string;
  /** SHA-256 over the sorted "table:id:version" lines of every row. */
  snapshot_id: string;
  meta: {
    dataset_version: string;
    base_currency: string;
    supported_currencies: string[];
  };
  tables: Record<string, SnapshotRow[]>;
}

export type OutboxStatus = 'pending' | 'applied' | 'conflict' | 'rejected' | 'superseded';

export interface OutboxEntry {
  seq: number;
  idempotency_key: string;
  table_name: string;
  record_id: string;
  op: 'upsert' | 'delete';
  payload: WireRow | null;
  base_version: string | null;
  created_at: string;
  status: OutboxStatus;
  message: string | null;
}

/** What a client sends in one push: the batch key is the SHA-256 of the items (sanad-contract-v1 section 6 style). */
export interface PushBatch {
  device_id: string;
  tenant_id: string;
  batch_key: string;
  items: {
    idempotency_key: string;
    table: string;
    record_id: string;
    op: 'upsert' | 'delete';
    payload: WireRow | null;
    base_version: string | null;
  }[];
}

export interface PushItemResult {
  idempotency_key: string;
  /** `duplicate`: the key was answered before; `original_status` says how, and nothing was applied again. */
  status: 'applied' | 'duplicate' | 'conflict' | 'rejected';
  original_status?: 'applied' | 'conflict' | 'rejected';
  /** The server's id of the conflict this entry was parked in (conflict, or a duplicate of one). */
  conflict_id?: number;
  reason?: string;
  /** applied: the version token the record has on the server now. */
  server_version?: string;
  /** conflict: what the server holds now (null when it was deleted there). */
  server_row?: WireRow | null;
  message?: string;
}

export interface PushResponse {
  results: PushItemResult[];
  /** The server's UTC time (`Y-m-dTH:i:sZ`, from its Laravel Clock). Optional: an older server does not send it. */
  server_time?: string;
}

export interface ConflictRecord {
  id: number;
  outbox_seq: number;
  table_name: string;
  record_id: string;
  local_payload: WireRow | null;
  server_row: WireRow | null;
  server_version: string | null;
  detected_at: string;
  resolution: 'keep_server' | 'keep_local' | null;
  resolved_at: string | null;
}

/** One record of a pulled page: the row as it is on the server now with its version token, or a delete. */
export interface PulledChange {
  seq: number;
  table: string;
  record_id: string;
  op: 'upsert' | 'delete';
  row?: WireRow;
  version?: string;
}

/** What a person decided on a conflict raised by this device's push; the entries are named by their idempotency keys. */
export interface PulledResolution {
  seq: number;
  conflict_id: number;
  decision: 'keep_server' | 'keep_local' | 'merge';
  decided_at: string;
  idempotency_keys: string[];
}

/** The body of GET /api/sync/pull. */
export interface ChangesPage {
  since: number;
  cursor: number;
  has_more: boolean;
  schema_version: number;
  changes: PulledChange[];
  resolutions: PulledResolution[];
  /** The server's UTC time (`Y-m-dTH:i:sZ`, from its Laravel Clock). Optional: an older server does not send it. */
  server_time?: string;
}

export interface ChangesReport {
  cursor: number;
  hasMore: boolean;
  inserted: number;
  updated: number;
  unchanged: number;
  deleted: number;
  keptLocal: number;
  conflicts: number;
}
