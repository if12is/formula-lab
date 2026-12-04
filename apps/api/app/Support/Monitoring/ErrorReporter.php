<?php

namespace App\Support\Monitoring;

use Throwable;

/**
 * V-04: where a reported exception goes besides the normal log. Provider-neutral: the driver is a config choice (config/monitoring.php
 * `error_reporting`), off by default. An implementation must never throw: reporting an error must not become a second error.
 */
interface ErrorReporter
{
    public function report(Throwable $exception): void;
}
