<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** The annexes of Regulation (EC) No 1223/2009 that CosIng exports as CSV. */
enum CosingAnnex: string
{
    use HasOptions;

    case II = 'II';
    case III = 'III';
    case IV = 'IV';
    case V = 'V';
    case VI = 'VI';
}
