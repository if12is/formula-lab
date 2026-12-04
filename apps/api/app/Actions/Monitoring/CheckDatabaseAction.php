<?php

namespace App\Actions\Monitoring;

use App\Enums\Monitoring\HealthCheckKey;
use App\Enums\Monitoring\HealthStatus;
use App\Support\DTOs\HealthCheckResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** A round trip to the database: one trivial query. */
final class CheckDatabaseAction
{
    public function __invoke(): HealthCheckResult
    {
        try {
            $started = hrtime(true);
            DB::selectOne('select 1 as ok');
            $millis = intdiv(hrtime(true) - $started, 1_000_000);
        } catch (Throwable $exception) {
            Log::warning('health.check_failed', ['check' => HealthCheckKey::Database->value, 'exception' => $exception::class]);

            return new HealthCheckResult(HealthCheckKey::Database, HealthStatus::Failing, __('system_health.database.failing'));
        }

        return new HealthCheckResult(HealthCheckKey::Database, HealthStatus::Ok, __('system_health.database.ok', ['ms' => $millis]), ['latency_ms' => $millis]);
    }
}
