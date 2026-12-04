<?php

namespace App\Enums\Quality;

use App\Enums\Concerns\HasOptions;

/** X-01: what sort of value a calculation read. */
enum UsageValueKind: string
{
    use HasOptions;

    case Price = 'price';
    case UnitCost = 'unit_cost';
    case Composition = 'composition';
    case IfraLimit = 'ifra_limit';
    case IfraCategory = 'ifra_category';
    case ActiveMatter = 'active_matter';
    case TierProfile = 'tier_profile';
}
