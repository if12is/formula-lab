<?php

namespace App\Enums\Landed;

use App\Enums\Concerns\HasOptions;

/** Which price the cost report costs the materials with: the stored price quote (default) or the delivered cost of a shipment (chosen explicitly). */
enum PriceBasis: string
{
    use HasOptions;

    case Quote = 'quote';
    case Delivered = 'delivered';
    /** The actual weighted-average purchase price from Sanad purchases (G-06), chosen explicitly like the delivered cost. */
    case Purchases = 'purchases';
}
