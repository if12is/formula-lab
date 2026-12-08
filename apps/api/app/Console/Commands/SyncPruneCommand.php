<?php

namespace App\Console\Commands;

use App\Services\Sync\SyncPruneService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** CL-2: `php artisan sync:prune` removes change-feed pointers older than sync.retention_days (90) that a newer pointer or a resolution makes unneeded (see PruneSyncChangesAction). Scheduled daily. */
class SyncPruneCommand extends Command
{
    protected $signature = 'sync:prune {--days= : override sync.retention_days for this run}';

    protected $description = 'Delete sync_changes pointers older than the retention (default 90 days) that a newer pointer of the same record supersedes';

    public function handle(SyncPruneService $service): int
    {
        $days = $this->option('days');
        $result = $service->run($days === null ? null : (int) $days);

        if ($result === null) {
            $this->components->info(__('sync.command.prune_off'));

            return self::SUCCESS;
        }

        Log::info('sync.prune', $result);
        $this->components->info(__('sync.command.pruned', ['count' => $result['deleted'], 'days' => $result['retention_days']]));

        return self::SUCCESS;
    }
}
