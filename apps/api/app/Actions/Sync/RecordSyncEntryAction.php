<?php

namespace App\Actions\Sync;

use App\Enums\Sync\SyncEntryStatus;
use App\Models\SyncEntry;
use App\Support\Sync\PushedEntry;
use App\Support\Sync\SyncActor;
use Illuminate\Database\UniqueConstraintViolationException;

/** Writes the answer given to one pushed entry. This row IS the idempotency record: the unique (tenant, key) index stops a second application. */
final class RecordSyncEntryAction
{
    /**
     * @param  array<string, string>  $reasonParams
     *
     * @throws UniqueConstraintViolationException When the key was answered meanwhile by a concurrent push.
     */
    public function __invoke(SyncActor $actor, PushedEntry $entry, ?string $batchKey, SyncEntryStatus $status, ?string $reason = null, array $reasonParams = [], ?string $serverVersion = null, ?int $conflictId = null): SyncEntry
    {
        return SyncEntry::query()->create([
            'tenant_id' => $actor->tenantId,
            'device_id' => $actor->deviceId,
            'idempotency_key' => $entry->key,
            'batch_key' => $batchKey,
            'table_name' => $entry->table,
            'record_id' => $entry->recordId,
            'op' => $entry->op,
            'base_version' => $entry->baseVersion,
            'status' => $status,
            'reason' => $reason,
            'reason_params' => $reasonParams === [] ? null : $reasonParams,
            'server_version' => $serverVersion,
            'conflict_id' => $conflictId,
        ]);
    }
}
