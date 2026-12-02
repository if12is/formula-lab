<?php

namespace App\Enums\Production;

use App\Enums\Concerns\HasOptions;

/** Q-06: which way the actual batch cost went against the calculated one (the engine's sign: actual minus calculated). */
enum CostVarianceDirection: string
{
    use HasOptions;

    case Over = 'over';
    case Under = 'under';
    case Equal = 'equal';
}
