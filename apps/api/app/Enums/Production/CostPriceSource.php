<?php

namespace App\Enums\Production;

use App\Enums\Concerns\HasOptions;

/** Q-06: where the price of a batch cost line came from, in the fixed order the engine tries them (delivered, purchases, recorded, quote). */
enum CostPriceSource: string
{
    use HasOptions;

    case Delivered = 'delivered';
    case Purchases = 'purchases';
    case Recorded = 'recorded';
    case Quote = 'quote';
}
