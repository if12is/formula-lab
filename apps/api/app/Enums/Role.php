<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * U-01: the four roles of the platform (owner decision, OWNER-DECISIONS item 1). What each one may open is config/rbac.php; what each one
 * is sent (costs, prices, percentages) is config/field_visibility.php. The case values are the keys of both files.
 */
enum Role: string
{
    use HasOptions;

    case Owner = 'owner';
    case Chemist = 'chemist';
    case Production = 'production';
    case Accountant = 'accountant';
}
