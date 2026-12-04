<?php

namespace App\Actions\Monitoring;

use App\Enums\Monitoring\HealthCheckKey;
use App\Enums\Monitoring\HealthStatus;
use App\Support\DTOs\HealthCheckResult;
use Illuminate\Support\Facades\Log;
use Throwable;

/** The storage directory (uploads, logs, cache) can be written and read back, and, when a floor is configured, still has free space. */
final class CheckStorageAction
{
    public function __invoke(): HealthCheckResult
    {
        $directory = storage_path('framework');
        $probe = $directory.DIRECTORY_SEPARATOR.'.health-probe-'.getmypid();

        try {
            $written = @file_put_contents($probe, 'ok');
            $readBack = $written === false ? false : @file_get_contents($probe);
            @unlink($probe);
        } catch (Throwable $exception) {
            Log::warning('health.check_failed', ['check' => HealthCheckKey::Storage->value, 'exception' => $exception::class]);
            $readBack = false;
        }

        if ($readBack !== 'ok') {
            return new HealthCheckResult(HealthCheckKey::Storage, HealthStatus::Failing, __('system_health.storage.failing'));
        }

        $freeBytes = @disk_free_space($directory);
        $freeMb = $freeBytes === false ? null : intdiv((int) $freeBytes, 1024 * 1024);
        $floor = config('monitoring.health.storage_min_free_mb');

        if ($floor !== null && $freeMb !== null && $freeMb < (int) $floor) {
            return new HealthCheckResult(HealthCheckKey::Storage, HealthStatus::Warning, __('system_health.storage.low_space', ['free' => $freeMb, 'floor' => (int) $floor]), ['free_mb' => $freeMb]);
        }

        return new HealthCheckResult(
            HealthCheckKey::Storage,
            HealthStatus::Ok,
            $freeMb === null ? __('system_health.storage.ok') : __('system_health.storage.ok_free', ['free' => $freeMb]),
            ['free_mb' => $freeMb],
        );
    }
}
