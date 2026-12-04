<?php

namespace App\Console\Commands;

use App\Services\Deploy\DeployPreflightService;
use App\Support\DTOs\MigrationScan;
use Illuminate\Console\Command;

class DeployPreflightCommand extends Command
{
    protected $signature = 'deploy:preflight {--require-backup : Also require a successful backup newer than monitoring.deploy.backup_max_age_hours} {--json : Print the verdict as JSON}';

    protected $description = 'Refuse a deploy when a pending migration is destructive without an approval marker (or a fresh backup is missing)';

    public function handle(DeployPreflightService $preflight): int
    {
        $result = $preflight->run((bool) $this->option('require-backup'));

        if ($this->option('json')) {
            $this->line((string) json_encode($result->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $result->passed() ? self::SUCCESS : self::FAILURE;
        }

        if ($result->pending === []) {
            $this->info(__('deploy.nothing_pending'));

            return self::SUCCESS;
        }

        $this->line(__('deploy.pending', ['count' => count($result->pending)]));
        foreach ($result->pending as $name) {
            $this->line('  - '.$name);
        }
        if ($result->freshInstall) {
            $this->line(__('deploy.fresh_install'));
        }

        foreach ($result->approved as $scan) {
            $this->warn(__('deploy.approved', ['migration' => $scan->name, 'operations' => $this->operations($scan), 'reason' => $scan->markerReason]));
        }
        foreach ($result->blocked as $scan) {
            $this->error(__($scan->hasMarker ? 'deploy.marker_without_reason' : 'deploy.blocked', ['migration' => $scan->name, 'operations' => $this->operations($scan), 'marker' => config('monitoring.deploy.marker')]));
        }
        if ($result->backupProblem !== null) {
            $this->error($result->backupProblem);
        }

        if (! $result->passed()) {
            $this->error(__('deploy.refused'));

            return self::FAILURE;
        }

        $this->info(__('deploy.passed'));

        return self::SUCCESS;
    }

    private function operations(MigrationScan $scan): string
    {
        return implode(', ', array_map(fn (string $operation): string => __('deploy.operations.'.$operation), $scan->operations));
    }
}
