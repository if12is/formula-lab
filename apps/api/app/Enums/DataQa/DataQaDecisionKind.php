<?php

namespace App\Enums\DataQa;

use App\Enums\Concerns\HasOptions;

/** What a person decided about a finding: accept (apply the proposed fix, or acknowledge when none) or reject (the data stays as it is). */
enum DataQaDecisionKind: string
{
    use HasOptions;

    case Accept = 'accept';
    case Reject = 'reject';
}
