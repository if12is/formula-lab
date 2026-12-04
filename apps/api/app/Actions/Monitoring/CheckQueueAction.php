<?php

namespace App\Actions\Monitoring;

use App\Enums\Monitoring\HealthCheckKey;
use App\Enums\Monitoring\HealthStatus;
use App\Support\DTOs\HealthCheckResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The queue connection answers (its size can be read: a dead Redis or a missing jobs table throws) and no job has failed for good.
 * The `sync` connection runs jobs inline, so there is no queue to watch: that is reported as not configured, not as a pass.
 */
final class CheckQueueAction
{
    public function __invoke(): HealthCheckResult
    {
        $connection = (string) config('queue.default');

        if ($connection === 'sync' || $connection === 'null') {
            return new HealthCheckResult(HealthCheckKey::Queue, HealthStatus::NotConfigured, __('system_health.queue.inline', ['connection' => $connection]), ['connection' => $connection]);
        }

        try {
            $pending = Queue::connection()->size();
        } catch (Throwable $exception) {
            Log::warning('health.check_failed', ['check' => HealthCheckKey::Queue->value, 'exception' => $exception::class]);

            return new HealthCheckResult(HealthCheckKey::Queue, HealthStatus::Failing, __('system_health.queue.failing', ['connection' => $connection]), ['connection' => $connection]);
        }

        $failed = $this->failedJobs();
        $meta = ['connection' => $connection, 'pending' => $pending, 'failed' => $failed];

        if ($failed > 0) {
            return new HealthCheckResult(HealthCheckKey::Queue, HealthStatus::Warning, __('system_health.queue.failed_jobs', ['count' => $failed, 'connection' => $connection]), $meta);
        }

        return new HealthCheckResult(HealthCheckKey::Queue, HealthStatus::Ok, __('system_health.queue.ok', ['connection' => $connection, 'pending' => $pending]), $meta);
    }

    private function failedJobs(): int
    {
        try {
            $table = (string) config('queue.failed.table', 'failed_jobs');

            return Schema::hasTable($table) ? DB::table($table)->count() : 0;
        } catch (Throwable) {
            return 0;
        }
    }
}
