<?php

namespace App\Services\Monitoring;

use App\Actions\Monitoring\CheckBackupFreshnessAction;
use App\Actions\Monitoring\CheckDatabaseAction;
use App\Actions\Monitoring\CheckEtlRunsAction;
use App\Actions\Monitoring\CheckQueueAction;
use App\Actions\Monitoring\CheckSanadSyncAction;
use App\Actions\Monitoring\CheckStorageAction;
use App\Enums\Monitoring\HealthStatus;
use App\Support\Clock\Clock;
use App\Support\DTOs\HealthCheckResult;
use App\Support\DTOs\HealthReport;

/** V-04: runs every health check and decides the overall status and whether the app is ready for traffic. Read-only: it writes nothing but a temp probe file. */
final class SystemHealthService
{
    public function __construct(
        private readonly CheckDatabaseAction $database,
        private readonly CheckQueueAction $queue,
        private readonly CheckStorageAction $storage,
        private readonly CheckBackupFreshnessAction $backup,
        private readonly CheckSanadSyncAction $sanadSync,
        private readonly CheckEtlRunsAction $etl,
        private readonly Clock $clock,
    ) {}

    public function report(): HealthReport
    {
        /** @var list<HealthCheckResult> $results */
        $results = [($this->database)(), ($this->queue)(), ($this->storage)(), ($this->backup)(), ($this->sanadSync)(), ($this->etl)()];

        $critical = (array) config('monitoring.health.critical');
        $ready = true;
        $overall = HealthStatus::Ok;

        foreach ($results as $result) {
            if ($result->status === HealthStatus::Failing && in_array($result->key->value, $critical, true)) {
                $ready = false;
            }
            if ($result->status->severity() > $overall->severity() && $result->status !== HealthStatus::NotConfigured) {
                $overall = $result->status;
            }
        }

        return new HealthReport($results, $overall, $ready, $this->clock->now()->toIso8601String());
    }
}
