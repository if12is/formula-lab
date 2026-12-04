<?php

namespace App\Enums\Etl;

use App\Enums\Concerns\HasOptions;

/** Skipped: the run did not start (another run holds the lock, or the source is not configured). It is a record, not a failure. */
enum EtlRunStatus: string
{
    use HasOptions;

    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
