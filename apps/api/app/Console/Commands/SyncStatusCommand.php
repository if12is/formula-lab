<?php

namespace App\Console\Commands;

use App\Services\Sync\SyncStatusService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** V-07: `php artisan sync:status` shows what the desktop sync is doing: the change feed head, answers given, open conflicts, and each device's last push. `--log` also writes it as one structured log line (what the scheduler does when an interval is configured). */
class SyncStatusCommand extends Command
{
    protected $signature = 'sync:status {--log : also write the numbers to the structured log} {--json : print JSON instead of tables}';

    protected $description = 'Show the desktop sync status: feed head, entries by answer, open conflicts, last push per device';

    public function handle(SyncStatusService $status): int
    {
        $report = $status->all();

        if ($this->option('log')) {
            Log::info('sync.status', ['head_seq' => $report['head_seq'], 'entries' => $report['entries'], 'open_conflicts' => $report['open_conflicts'], 'devices' => count($report['devices'])]);
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->line(__('sync.command.head', ['seq' => $report['head_seq']]));
        $this->line(__('sync.command.conflicts', ['open' => $report['open_conflicts'], 'resolved' => $report['resolved_conflicts']]));
        $this->table(
            [__('sync.command.columns.status'), __('sync.command.columns.entries')],
            array_map(fn (string $name, int $count): array => [$name, $count], array_keys($report['entries']), array_values($report['entries'])),
        );
        $this->table(
            [__('sync.command.columns.device'), __('sync.command.columns.last_push'), __('sync.command.columns.entries'), __('sync.command.columns.applied'), __('sync.command.columns.conflicts'), __('sync.command.columns.rejected')],
            array_map(fn (array $device): array => [$device['device_id'], $device['last_push_at'] ?? '-', $device['entries'], $device['applied'], $device['conflicts'], $device['rejected']], $report['devices']),
        );

        return self::SUCCESS;
    }
}
