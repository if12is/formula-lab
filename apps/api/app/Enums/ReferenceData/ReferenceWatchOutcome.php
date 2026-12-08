<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** What one look at a watched page found, compared with the previous readable look at the same page. */
enum ReferenceWatchOutcome: string
{
    use HasOptions;

    /** The first readable look: there is nothing to compare with yet, so nothing is flagged. */
    case FirstSeen = 'first_seen';
    case Unchanged = 'unchanged';
    case Changed = 'changed';
    /** The page could not be read (network, refusal, an error status): the log says why; the previous look stays the baseline. */
    case Unreachable = 'unreachable';
    /** The source has no address configured yet (a person must supply it): recorded, never guessed. */
    case NotConfigured = 'not_configured';
}
