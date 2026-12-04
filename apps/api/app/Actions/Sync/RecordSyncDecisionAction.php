<?php

namespace App\Actions\Sync;

use App\Enums\Sync\SyncResolution;
use App\Models\SyncChange;
use App\Models\SyncConflict;
use App\Models\SyncConflictDecision;

/** Writes a person's decision on a conflict (who, when, why, what was applied) and queues it for the device whose push raised the conflict. Written once. */
final class RecordSyncDecisionAction
{
    /**
     * @param  array<string, mixed>|null  $mergedRow
     * @param  array<string, string|null>|null  $applied  record ("table/id") => version token on the server after the decision
     */
    public function __invoke(SyncConflict $conflict, SyncResolution $decision, string $reason, ?array $mergedRow, ?int $userId, ?array $applied, ?string $resultVersion): SyncConflictDecision
    {
        $row = SyncConflictDecision::query()->create([
            'sync_conflict_id' => $conflict->getKey(),
            'decision' => $decision,
            'reason' => $reason,
            'merged_row' => $mergedRow,
            'user_id' => $userId,
            'applied' => $applied,
            'result_version' => $resultVersion,
        ]);

        SyncChange::query()->create([
            'tenant_id' => $conflict->tenant_id,
            'kind' => 'resolution',
            'device_id' => $conflict->device_id,
            'decision_id' => $row->getKey(),
        ]);

        return $row->refresh();
    }
}
