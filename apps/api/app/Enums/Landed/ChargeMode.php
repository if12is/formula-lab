<?php

namespace App\Enums\Landed;

use App\Enums\Concerns\HasOptions;

/** How a shipment charge is worked out: a paid amount, or (duty only) each line's own duty rate. */
enum ChargeMode: string
{
    use HasOptions;

    case Amount = 'amount';
    case LineRates = 'line_rates';
}
