<?php

namespace App\Services\Monitoring;

use App\Support\DTOs\HealthReport;
use App\Support\Monitoring\ErrorReporter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * V-04: the scheduled self-check. Runs the readiness report, writes one structured log line (error level when the app is not ready, warning when
 * degraded), keeps the newest result for the health screen, and hands a not-ready result to the error reporting hook.
 */
final class UptimeSelfCheckService
{
    public function __construct(private readonly SystemHealthService $health, private readonly ErrorReporter $errors) {}

    public function run(): HealthReport
    {
        $report = $this->health->report();
        $statuses = $report->toPublicArray()['checks'];
        $context = ['overall' => $report->overall->value, 'ready' => $report->ready, 'checks' => $statuses];

        if (! $report->ready) {
            Log::error('uptime.self_check', $context);
            $this->errors->report(new RuntimeException('uptime.self_check.not_ready'));
        } elseif ($report->overall->severity() >= 2) {
            Log::warning('uptime.self_check', $context);
        } else {
            Log::info('uptime.self_check', $context);
        }

        Cache::forever((string) config('monitoring.self_check.cache_key'), $report->toArray());

        return $report;
    }

    /** The newest stored result, or null when the self-check has not run yet. @return array<string, mixed>|null */
    public function last(): ?array
    {
        $stored = Cache::get((string) config('monitoring.self_check.cache_key'));

        return is_array($stored) ? $stored : null;
    }
}
