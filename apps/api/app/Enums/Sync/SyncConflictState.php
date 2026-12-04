<?php

namespace App\Enums\Sync;

use App\Enums\Concerns\HasOptions;

/** The state of a conflict, derived from whether a decision exists. */
enum SyncConflictState: string
{
    use HasOptions;

    case Open = 'open';
    case Resolved = 'resolved';
}
