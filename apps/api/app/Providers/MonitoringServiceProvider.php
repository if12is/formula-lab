<?php

namespace App\Providers;

use App\Support\Monitoring\ErrorReporter;
use App\Support\Monitoring\GuardedErrorReporter;
use App\Support\Monitoring\LogErrorReporter;
use App\Support\Monitoring\NullErrorReporter;
use App\Support\Monitoring\WebhookErrorReporter;
use Illuminate\Support\ServiceProvider;

/** V-04: binds the error reporting hook to the driver named in config/monitoring.php (off by default). */
class MonitoringServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ErrorReporter::class, function ($app): ErrorReporter {
            $driver = match ((string) config('monitoring.error_reporting.driver')) {
                'log' => $app->make(LogErrorReporter::class),
                'webhook' => $app->make(WebhookErrorReporter::class),
                default => new NullErrorReporter,
            };

            return new GuardedErrorReporter($driver);
        });
    }
}
