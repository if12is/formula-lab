<?php

namespace App\Services\Sync;

use App\Actions\Sync\PruneSyncChangesAction;
use App\Support\Clock\Clock;

/** CL-2: applies the retention of the change feed (config sync.retention_days, 90 by owner decision) at the Clock's "now". */
final class SyncPruneService
{
    public function __construct(private readonly PruneSyncChangesAction $prune, private readonly Clock $clock) {}

    /** @return array{retention_days: int, deleted: int}|null null when retention is switched off (0 / null) */
    public function run(?int $retentionDays = null): ?array
    {
        $days = $retentionDays ?? (int) config('sync.retention_days');
        if ($days <= 0) {
            return null;
        }

        return ['retention_days' => $days, 'deleted' => ($this->prune)($this->clock->now()->subDays($days))];
    }
}
