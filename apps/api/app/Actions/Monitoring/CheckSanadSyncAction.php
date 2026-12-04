<?php

namespace App\Actions\Monitoring;

use App\Enums\Monitoring\HealthCheckKey;
use App\Enums\Monitoring\HealthStatus;
use App\Models\SanadSyncCursor;
use App\Support\Clock\Clock;
use App\Support\DTOs\HealthCheckResult;

/**
 * The newest pull from Sanad (sanad_sync_cursors.last_synced_at) is recent and did not fail. Until the LAN address and token are set the link is
 * reported as not configured. A configured link that never pulled is a warning.
 */
final class CheckSanadSyncAction
{
    public function __construct(private readonly Clock $clock) {}

    public function __invoke(): HealthCheckResult
    {
        if (blank(config('sanad.client.base_url')) || blank(config('sanad.client.token'))) {
            return new HealthCheckResult(HealthCheckKey::SanadSync, HealthStatus::NotConfigured, __('system_health.sanad_sync.not_configured'));
        }

        $maxMinutes = (int) config('monitoring.health.sanad_sync_max_age_minutes');

        $latest = SanadSyncCursor::query()->whereNotNull('last_synced_at')->latest('last_synced_at')->first();
        if ($latest === null) {
            return new HealthCheckResult(HealthCheckKey::SanadSync, HealthStatus::Warning, __('system_health.sanad_sync.never'));
        }

        $ageMinutes = (int) $latest->last_synced_at->diffInMinutes($this->clock->now(), true);
        $meta = ['last_synced_at' => $latest->last_synced_at->toIso8601String(), 'age_minutes' => $ageMinutes, 'last_status' => $latest->last_status, 'max_age_minutes' => $maxMinutes];

        if ($ageMinutes > $maxMinutes) {
            return new HealthCheckResult(HealthCheckKey::SanadSync, HealthStatus::Warning, __('system_health.sanad_sync.stale', ['minutes' => $ageMinutes, 'max' => $maxMinutes]), $meta);
        }

        if ($latest->last_status === 'failed') {
            return new HealthCheckResult(HealthCheckKey::SanadSync, HealthStatus::Warning, __('system_health.sanad_sync.failed'), $meta);
        }

        return new HealthCheckResult(HealthCheckKey::SanadSync, HealthStatus::Ok, __('system_health.sanad_sync.ok', ['minutes' => $ageMinutes]), $meta);
    }
}
