<?php

namespace App\Support\Monitoring;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Wraps the configured driver with the rules every driver shares: off unless error_reporting.enabled, a list of exceptions that are answers
 * rather than faults, and a throttle so one failing line cannot send a flood (the same class + file:line at most once per throttle_seconds).
 */
final class GuardedErrorReporter implements ErrorReporter
{
    public function __construct(private readonly ErrorReporter $driver) {}

    public function report(Throwable $exception): void
    {
        try {
            if (! config('monitoring.error_reporting.enabled')) {
                return;
            }

            foreach ((array) config('monitoring.error_reporting.ignore') as $ignored) {
                if ($exception instanceof $ignored) {
                    return;
                }
            }

            $seconds = (int) config('monitoring.error_reporting.throttle_seconds');
            if ($seconds > 0 && ! Cache::add('monitoring.error_reported.'.ErrorReportPayload::fingerprint($exception), 1, $seconds)) {
                return;
            }

            $this->driver->report($exception);
        } catch (Throwable) {
            // Reporting never throws.
        }
    }
}
