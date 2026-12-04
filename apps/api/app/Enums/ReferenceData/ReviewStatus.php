<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** A hand-extracted value starts as needing a second pair of eyes; it is reviewed once the file names who checked it against the source. */
enum ReviewStatus: string
{
    use HasOptions;

    case NeedsReview = 'needs_review';
    case Reviewed = 'reviewed';
}
