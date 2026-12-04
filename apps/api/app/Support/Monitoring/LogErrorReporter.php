<?php

namespace App\Support\Monitoring;

use Illuminate\Support\Facades\Log;
use Throwable;

/** Writes one structured `error.reported` line on the configured channel. */
final class LogErrorReporter implements ErrorReporter
{
    public function __construct(private readonly ErrorReportPayload $payload) {}

    public function report(Throwable $exception): void
    {
        try {
            Log::channel((string) config('monitoring.error_reporting.log_channel'))->error('error.reported', $this->payload->for($exception));
        } catch (Throwable) {
            // Reporting never throws.
        }
    }
}
