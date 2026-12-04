<?php

namespace App\Actions\Monitoring;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Monitoring\HealthCheckKey;
use App\Enums\Monitoring\HealthStatus;
use App\Models\EtlRun;
use App\Support\Clock\Clock;
use App\Support\DTOs\HealthCheckResult;
use Carbon\CarbonImmutable;

/**
 * V-03 / V-04: each scheduled import (CosIng weekly, prices daily) has a successful run in etl_runs younger than its limit (config/reference_data.php), and no
 * failed run after the last success. A job that never ran is a warning; one that only ever skipped because its source is not configured is "not configured"
 * (the Sanad link before the LAN address is set), never a pass.
 */
final class CheckEtlRunsAction
{
    public function __construct(private readonly Clock $clock) {}

    public function __invoke(): HealthCheckResult
    {
        $now = $this->clock->now();
        $worst = HealthStatus::Ok;
        $details = [];
        $meta = [];

        foreach (EtlJob::scheduled() as $job) {
            $limitHours = (int) config('reference_data.schedule.'.$job->configKey().'.max_age_hours');
            [$status, $detail, $facts] = $this->job($job, $limitHours, $now);
            $details[] = $detail;
            $meta += $facts;

            if ($status->severity() > $worst->severity() && $status !== HealthStatus::NotConfigured) {
                $worst = $status;
            }
            if ($worst === HealthStatus::Ok && $status === HealthStatus::NotConfigured) {
                $worst = HealthStatus::NotConfigured;
            }
        }

        return new HealthCheckResult(HealthCheckKey::Etl, $worst, implode(' ', $details), $meta);
    }

    /** @return array{0: HealthStatus, 1: string, 2: array<string, scalar|null>} */
    private function job(EtlJob $job, int $limitHours, CarbonImmutable $now): array
    {
        $name = $job->label();
        $lastSuccess = EtlRun::query()->where('job', $job)->where('status', EtlRunStatus::Succeeded)->latest('finished_at')->first();
        $latest = EtlRun::query()->where('job', $job)->latest('finished_at')->first();

        if ($lastSuccess === null) {
            if ($latest === null) {
                return [HealthStatus::Warning, __('system_health.etl.never', ['job' => $name]), ["{$job->configKey()}_last_success_at" => null]];
            }

            if ($latest->status === EtlRunStatus::Skipped) {
                return [HealthStatus::NotConfigured, __('system_health.etl.only_skipped', ['job' => $name]), ["{$job->configKey()}_last_success_at" => null]];
            }

            return [HealthStatus::Warning, __('system_health.etl.failed_never_succeeded', ['job' => $name]), ["{$job->configKey()}_last_success_at" => null]];
        }

        $ageHours = intdiv((int) $lastSuccess->finished_at->diffInMinutes($now, true), 60);
        $facts = ["{$job->configKey()}_last_success_at" => $lastSuccess->finished_at->toIso8601String(), "{$job->configKey()}_age_hours" => $ageHours, "{$job->configKey()}_max_age_hours" => $limitHours];

        if ($ageHours > $limitHours) {
            return [HealthStatus::Warning, __('system_health.etl.stale', ['job' => $name, 'hours' => $ageHours, 'max' => $limitHours]), $facts];
        }

        $failedSince = EtlRun::query()->where('job', $job)->where('status', EtlRunStatus::Failed)->where('finished_at', '>', $lastSuccess->finished_at)->exists();

        if ($failedSince) {
            return [HealthStatus::Warning, __('system_health.etl.failed_since', ['job' => $name, 'hours' => $ageHours]), $facts];
        }

        return [HealthStatus::Ok, __('system_health.etl.ok', ['job' => $name, 'hours' => $ageHours]), $facts];
    }
}
