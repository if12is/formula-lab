<?php

namespace App\Support\Monitoring;

use Throwable;

/** The default: error reporting is off. */
final class NullErrorReporter implements ErrorReporter
{
    public function report(Throwable $exception): void {}
}
