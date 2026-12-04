<?php

namespace App\Actions\Sync;

use App\Enums\Sync\SyncConflictReason;
use App\Models\SyncConflict;
use App\Support\Sync\PushedEntry;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncGroup;
use App\Support\Sync\SyncStateReader;

/** Parks a conflicting group: both sides as they are at this moment (the device's entries; what the server holds for every record involved), which device, and why. Written once. */
final class RecordSyncConflictAction
{
    public function __construct(private readonly SyncStateReader $state) {}

    /** @param  list<array{table: string, record_id: string}>  $related */
    public function __invoke(SyncActor $actor, SyncGroup $group, PushedEntry $offender, SyncConflictReason $reason, array $related): SyncConflict
    {
        $rows = [];
        foreach ($group->entries() as $entry) {
            $rows["{$entry->table}/{$entry->recordId}"] = $this->state->state($entry->table, $entry->recordId, $actor->tenantId);
        }
        foreach ($related as $record) {
            $rows["{$record['table']}/{$record['record_id']}"] ??= $this->state->state($record['table'], $record['record_id'], $actor->tenantId);
        }
        $current = $rows["{$offender->table}/{$offender->recordId}"];

        return SyncConflict::query()->create([
            'tenant_id' => $actor->tenantId,
            'device_id' => $actor->deviceId,
            'table_name' => $offender->table,
            'record_id' => $offender->recordId,
            'idempotency_key' => $offender->key,
            'reason' => $reason,
            'base_version' => $offender->baseVersion,
            'server_version' => $current['version'],
            'local_state' => ['root' => $group->root->key, 'entries' => array_map(fn (PushedEntry $entry): array => $entry->toArray(), $group->entries())],
            'server_state' => ['rows' => array_values($rows)],
        ]);
    }
}
