<?php

namespace App\Enums\Monitoring;

use App\Enums\Concerns\HasOptions;

/** The things a readiness probe looks at. */
enum HealthCheckKey: string
{
    use HasOptions;

    case Database = 'database';
    case Queue = 'queue';
    case Storage = 'storage';
    case Backup = 'backup';
    case SanadSync = 'sanad_sync';
    case Etl = 'etl';
}
