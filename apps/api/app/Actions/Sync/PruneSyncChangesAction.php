<?php

namespace App\Actions\Sync;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Deletes the change-feed pointers recorded before `$cutoff` that no device can still need (CL-2, OWNER-DECISIONS item 8):
 *
 *  - a `row` pointer that a NEWER pointer of the same record supersedes (the pull reads the record as it is now, so the newest pointer says
 *    everything; `since=0` still returns every record, and no upsert is ever lost);
 *  - a `resolution` pointer (the decision itself stays in sync_conflict_decisions).
 *
 * The newest pointer of a record is kept whatever its age, including a `delete`, so a device that was offline longer than the retention still learns of it.
 * Device pull cursors are not tracked on the server (a device holds its own `since`), which is why pruning is built so that a late cursor loses nothing.
 */
final class PruneSyncChangesAction
{
    /** @return int rows deleted */
    public function __invoke(CarbonImmutable $cutoff): int
    {
        return DB::affectingStatement(<<<'SQL'
delete from sync_changes c
where c.recorded_at < ?
  and (
    c.kind = 'resolution'
    or exists (
      select 1 from sync_changes n
      where n.kind = 'row'
        and n.seq > c.seq
        and n.table_name = c.table_name
        and n.record_id = c.record_id
        and n.tenant_id is not distinct from c.tenant_id
    )
  )
SQL, [$cutoff->utc()->format('Y-m-d H:i:sP')]);
    }
}
