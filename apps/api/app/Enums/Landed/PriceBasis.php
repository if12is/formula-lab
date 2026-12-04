<?php

namespace App\Enums\Landed;

use App\Enums\Concerns\HasOptions;
use App\Exceptions\Domain\PriceBasisConfigException;

/** Which price the cost report costs the materials with: the stored price quote (default) or the delivered cost of a shipment (chosen explicitly). */
enum PriceBasis: string
{
    use HasOptions;

    case Quote = 'quote';
    case Delivered = 'delivered';
    /** The actual weighted-average purchase price from Sanad purchases (G-06), chosen explicitly like the delivered cost. */
    case Purchases = 'purchases';

    /**
     * The basis used when nothing is chosen: `costing.default_price_basis` (env COSTING_DEFAULT_PRICE_BASIS), the one place every screen reads it from.
     *
     * @throws PriceBasisConfigException When the configured value is not one of the cases.
     */
    public static function configured(): self
    {
        $value = config('costing.default_price_basis');

        return is_string($value) ? (self::tryFrom($value) ?? throw PriceBasisConfigException::invalid($value)) : throw PriceBasisConfigException::invalid(get_debug_type($value));
    }
}
