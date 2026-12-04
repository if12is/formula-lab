<?php

namespace App\Enums\DataQa;

use App\Enums\Concerns\HasOptions;

/** Where a finding stands: open, decided by a person, or resolved (the data no longer shows it). Derived, never stored. */
enum DataQaFindingStatus: string
{
    use HasOptions;

    case Open = 'open';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Resolved = 'resolved';
}
