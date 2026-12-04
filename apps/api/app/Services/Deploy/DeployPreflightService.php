<?php

namespace App\Services\Deploy;

use App\Actions\Deploy\ScanMigrationAction;
use App\Enums\Backup\BackupRunKind;
use App\Enums\Backup\BackupRunStatus;
use App\Models\BackupRun;
use App\Support\Clock\Clock;
use App\Support\DTOs\DeployPreflightResult;
use Illuminate\Database\Migrations\Migrator;

/**
 * V-05: the gate before `migrate`. Lists the pending migrations, scans each for destructive operations, and refuses (see DeployPreflightResult)
 * when one has no approval marker with a reason. When a backup is required (always when an approved destructive migration is pending, or with
 * --require-backup) the newest successful backup must be younger than monitoring.deploy.backup_max_age_hours.
 */
final class DeployPreflightService
{
    public function __construct(
        private readonly Migrator $migrator,
        private readonly ScanMigrationAction $scan,
        private readonly Clock $clock,
    ) {}

    public function run(bool $requireBackup): DeployPreflightResult
    {
        $files = $this->migrator->getMigrationFiles(array_merge([database_path('migrations')], $this->migrator->paths()));
        $ran = $this->ran();
        $freshInstall = $ran === [];

        $pending = array_values(array_diff(array_keys($files), $ran));
        sort($pending);

        $blocked = [];
        $approved = [];
        if (! $freshInstall) {
            foreach ($pending as $name) {
                $scan = ($this->scan)($files[$name]);
                if (! $scan->isDestructive()) {
                    continue;
                }
                if ($scan->isApproved()) {
                    $approved[] = $scan;
                } else {
                    $blocked[] = $scan;
                }
            }
        }

        $backupRequired = ($requireBackup && $pending !== []) || $approved !== [];

        return new DeployPreflightResult(
            $pending,
            $freshInstall,
            $blocked,
            $approved,
            $backupRequired,
            $backupRequired ? $this->backupProblem() : null,
        );
    }

    /** @return list<string> */
    private function ran(): array
    {
        $repository = $this->migrator->getRepository();

        return $repository->repositoryExists() ? array_values($repository->getRan()) : [];
    }

    private function backupProblem(): ?string
    {
        $maxHours = (int) config('monitoring.deploy.backup_max_age_hours');

        $latest = BackupRun::query()
            ->where('kind', BackupRunKind::Backup)
            ->where('status', BackupRunStatus::Succeeded)
            ->latest('finished_at')
            ->first();

        if ($latest === null) {
            return __('deploy.backup_none');
        }

        $ageMinutes = (int) $latest->finished_at->diffInMinutes($this->clock->now(), true);

        return $ageMinutes > $maxHours * 60 ? __('deploy.backup_stale', ['minutes' => $ageMinutes, 'max' => $maxHours]) : null;
    }
}
