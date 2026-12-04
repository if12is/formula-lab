<?php

namespace App\Enums\Monitoring;

use App\Enums\Concerns\HasOptions;

/**
 * The outcome of one health check, or of the whole report. NotConfigured is its own state: a link that was never set up is neither a pass nor a fault.
 * Severity runs Ok < NotConfigured < Warning < Failing; the overall status of a report is its worst one (NotConfigured does not lower an Ok).
 */
enum HealthStatus: string
{
    use HasOptions;

    case Ok = 'ok';
    case NotConfigured = 'not_configured';
    case Warning = 'warning';
    case Failing = 'failing';

    public function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::NotConfigured => 1,
            self::Warning => 2,
            self::Failing => 3,
        };
    }
}
