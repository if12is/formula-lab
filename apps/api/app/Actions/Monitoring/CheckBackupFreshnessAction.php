<?php

namespace App\Actions\Monitoring;

use App\Enums\Backup\BackupRunKind;
use App\Enums\Backup\BackupRunStatus;
use App\Enums\Monitoring\HealthCheckKey;
use App\Enums\Monitoring\HealthStatus;
use App\Models\BackupRun;
use App\Support\Clock\Clock;
use App\Support\DTOs\HealthCheckResult;

/**
 * The newest successful backup in backup_runs is younger than monitoring.health.backup_max_age_hours. No backup at all is a warning, never a pass,
 * and a failed attempt newer than the last success is called out (the backup log is the only alarm the backup commands have).
 */
final class CheckBackupFreshnessAction
{
    public function __construct(private readonly Clock $clock) {}

    public function __invoke(): HealthCheckResult
    {
        $maxHours = (int) config('monitoring.health.backup_max_age_hours');
        $now = $this->clock->now();

        $lastSuccess = BackupRun::query()
            ->where('kind', BackupRunKind::Backup)
            ->where('status', BackupRunStatus::Succeeded)
            ->latest('finished_at')
            ->first();

        if ($lastSuccess === null) {
            return new HealthCheckResult(HealthCheckKey::Backup, HealthStatus::Warning, __('system_health.backup.none'));
        }

        $ageMinutes = (int) $lastSuccess->finished_at->diffInMinutes($now, true);
        $meta = ['last_success_at' => $lastSuccess->finished_at->toIso8601String(), 'age_minutes' => $ageMinutes, 'max_age_hours' => $maxHours];

        $failedSince = BackupRun::query()
            ->where('kind', BackupRunKind::Backup)
            ->where('status', BackupRunStatus::Failed)
            ->where('finished_at', '>', $lastSuccess->finished_at)
            ->exists();

        if ($ageMinutes > $maxHours * 60) {
            return new HealthCheckResult(HealthCheckKey::Backup, HealthStatus::Warning, __('system_health.backup.stale', ['hours' => intdiv($ageMinutes, 60), 'max' => $maxHours]), $meta);
        }

        if ($failedSince) {
            return new HealthCheckResult(HealthCheckKey::Backup, HealthStatus::Warning, __('system_health.backup.failed_since', ['hours' => intdiv($ageMinutes, 60)]), $meta);
        }

        return new HealthCheckResult(HealthCheckKey::Backup, HealthStatus::Ok, __('system_health.backup.ok', ['hours' => intdiv($ageMinutes, 60)]), $meta);
    }
}
