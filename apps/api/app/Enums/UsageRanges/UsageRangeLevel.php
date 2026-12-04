<?php

namespace App\Enums\UsageRanges;

use App\Enums\Concerns\HasOptions;

/** How wide the product category of a usage range is: a whole PUC product family (its types included) or one PUC product type. */
enum UsageRangeLevel: string
{
    use HasOptions;

    case Family = 'family';
    case Type = 'type';
}
