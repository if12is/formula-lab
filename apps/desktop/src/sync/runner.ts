/**
 * One sync cycle (V-07): push every pending unit, then pull every page after the saved cursor, then settle the decisions people took on this
 * device's conflicts. It stops at the first transport error and leaves everything it already applied (each step is its own transaction), so the
 * next cycle simply continues: pushes are idempotent and the pull cursor only moves after a page was applied.
 */
import { getMeta, type Db } from '../db/database';
import { settleFromServer, type SettleReport } from './conflicts';
import { applyPushResults, buildPushBatch, type ApplyReport } from './outbox';
import { applyChanges } from './pull';
import type { SyncTransport } from './transport';

export interface CycleReport {
  pushed: ApplyReport;
  pulled: { pages: number; inserted: number; updated: number; deleted: number; conflicts: number };
  settled: SettleReport;
  cursor: number;
  /** The server's own time as the last answer of this cycle gave it (U-09: a trusted time for the licence clock check), or null when the server sent none. */
  serverTime: string | null;
}

/** The pull cursor: the last change number this device applied (0 = nothing, the server then sends everything). */
export const cursorOf = (db: Db): number => Number(getMeta(db, 'sync_cursor') ?? '0');

export async function syncOnce(db: Db, transport: SyncTransport, now: () => string, pushBatchLimit = 100): Promise<CycleReport> {
  const pushed: ApplyReport = { applied: 0, conflicts: 0, rejected: 0, unknown: 0 };
  let serverTime: string | null = null;
  // a batch whose every entry is answered leaves nothing pending in it; the loop ends when nothing is left or an answer did not move anything
  for (;;) {
    const batch = buildPushBatch(db, pushBatchLimit);
    if (batch === null) {
      break;
    }
    const response = await transport.push(batch);
    serverTime = response.server_time ?? serverTime;
    const report = applyPushResults(db, response.results, now());
    pushed.applied += report.applied;
    pushed.conflicts += report.conflicts;
    pushed.rejected += report.rejected;
    pushed.unknown += report.unknown;
    if (report.applied + report.conflicts + report.rejected === 0) {
      break; // the server answered but nothing was settled (replays of old keys): do not spin
    }
  }

  const pulled = { pages: 0, inserted: 0, updated: 0, deleted: 0, conflicts: 0 };
  const resolutions = [];
  for (;;) {
    const page = await transport.pull(cursorOf(db));
    serverTime = page.server_time ?? serverTime;
    const report = applyChanges(db, page, now());
    pulled.pages += 1;
    pulled.inserted += report.inserted;
    pulled.updated += report.updated;
    pulled.deleted += report.deleted;
    pulled.conflicts += report.conflicts;
    resolutions.push(...page.resolutions);
    if (!report.hasMore) {
      break;
    }
  }

  // after the rows: a decision's effect on the data has been pulled by now
  return { pushed, pulled, settled: settleFromServer(db, resolutions, now()), cursor: cursorOf(db), serverTime };
}
