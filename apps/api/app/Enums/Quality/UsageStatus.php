<?php

namespace App\Enums\Quality;

use App\Enums\Concerns\HasOptions;

/** X-01: what a calculation found for a value it needed: a value with a level, a value with no recorded level, or nothing. */
enum UsageStatus: string
{
    use HasOptions;

    case Known = 'known';
    case Unknown = 'unknown';
    case Missing = 'missing';
}
