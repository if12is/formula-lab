<?php

namespace App\Services\Sync;

use App\Exceptions\Domain\SyncException;
use App\Models\SyncChange;
use App\Models\SyncConflictDecision;
use App\Models\SyncEntry;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncStateReader;
use Illuminate\Database\Eloquent\Builder;

/**
 * V-07: the incremental pull. The device says the last change sequence it has (`since`); the server returns the changes after it that this
 * tenant may see, each as the row as it is NOW with its version token (or a delete), plus the decisions people took on this device's conflicts.
 *
 * A change number is given when the write happens, not when it commits, so two writers can commit out of order. A change is therefore only
 * handed out once its transaction is finished: `txid` must be below the oldest transaction still open (pg_snapshot_xmin), or be this
 * transaction's own. A device that asks again with the cursor it was given never skips a change.
 */
final class SyncPullService
{
    public function __construct(private readonly SyncStateReader $state) {}

    /**
     * @return array{since: int, cursor: int, has_more: bool, schema_version: int, changes: list<array<string, mixed>>, resolutions: list<array<string, mixed>>}
     *
     * @throws SyncException When `since` is ahead of the server (it was restored from an older backup): the device must start again from a snapshot.
     */
    public function pull(SyncActor $actor, int $since): array
    {
        // The head is the install's counter (a restore from an older backup is what `since` ahead of it detects), so it is read across tenants; the rows below stay narrowed.
        if ($since < 0 || $since > (int) SyncChange::withoutGlobalScopes()->max('seq')) {
            throw SyncException::sinceInvalid();
        }

        $limit = max(1, (int) config('sync.pull_page_size'));
        $page = $this->visible($actor)->where('seq', '>', $since)->orderBy('seq')->limit($limit + 1)->get(['seq', 'kind', 'table_name', 'record_id', 'decision_id']);
        $hasMore = $page->count() > $limit;
        $page = $page->take($limit);
        $cursor = (int) ($page->last()?->seq ?? $since);

        return [
            'since' => $since,
            'cursor' => $cursor,
            'has_more' => $hasMore,
            'schema_version' => $this->state->schema()->schemaVersion,
            'changes' => $this->changes($actor, $page->where('kind', 'row')->values()->all()),
            'resolutions' => $this->resolutions($actor, $page->where('kind', 'resolution')->values()->all()),
        ];
    }

    /** @return Builder<SyncChange> */
    private function visible(SyncActor $actor): Builder
    {
        return SyncChange::query()
            ->whereRaw('(txid < (pg_snapshot_xmin(pg_current_snapshot()))::text::bigint or txid = (pg_current_xact_id_if_assigned())::text::bigint)')
            ->where(fn (Builder $scope) => $scope
                ->where(fn (Builder $row) => $row->where('kind', 'row')->where(fn (Builder $owner) => $owner->whereNull('tenant_id')->orWhere('tenant_id', $actor->tenantId)))
                ->orWhere(fn (Builder $resolution) => $resolution->where('kind', 'resolution')->where('tenant_id', $actor->tenantId)->where('device_id', $actor->deviceId)));
    }

    /**
     * One change per record in the page (the latest), read as the row is now: a record that is gone is a delete whatever the pointer said.
     *
     * @param  list<SyncChange>  $rows
     * @return list<array<string, mixed>>
     */
    private function changes(SyncActor $actor, array $rows): array
    {
        $latest = [];
        foreach ($rows as $change) {
            $latest["{$change->table_name}/{$change->record_id}"] = $change;
        }

        $ids = [];
        foreach ($latest as $change) {
            $ids[$change->table_name][] = (string) $change->record_id;
        }
        $current = [];
        foreach ($ids as $table => $list) {
            foreach ($this->state->rows($table, $actor->tenantId, $list) as $row) {
                $current["{$table}/{$row['id']}"] = $row;
            }
        }

        $out = [];
        foreach ($latest as $key => $change) {
            $row = $current[$key] ?? null;
            $out[] = $row === null
                ? ['seq' => (int) $change->seq, 'table' => $change->table_name, 'record_id' => (string) $change->record_id, 'op' => 'delete']
                : ['seq' => (int) $change->seq, 'table' => $change->table_name, 'record_id' => (string) $change->record_id, 'op' => 'upsert', 'row' => $row, 'version' => $this->state->version($row)];
        }
        usort($out, fn (array $a, array $b): int => $a['seq'] <=> $b['seq']);

        return $out;
    }

    /**
     * @param  list<SyncChange>  $rows
     * @return list<array<string, mixed>>
     */
    private function resolutions(SyncActor $actor, array $rows): array
    {
        $out = [];
        foreach ($rows as $change) {
            $decision = SyncConflictDecision::query()->find($change->decision_id);
            if ($decision === null) {
                continue;
            }
            $out[] = [
                'seq' => (int) $change->seq,
                'conflict_id' => (int) $decision->sync_conflict_id,
                'decision' => $decision->decision->value,
                'decided_at' => $decision->decided_at->toIso8601String(),
                'idempotency_keys' => SyncEntry::query()->where('tenant_id', $actor->tenantId)->where('conflict_id', $decision->sync_conflict_id)->orderBy('id')->pluck('idempotency_key')->all(),
            ];
        }

        return $out;
    }
}
