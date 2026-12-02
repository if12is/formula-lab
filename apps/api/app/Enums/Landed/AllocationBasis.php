<?php

namespace App\Enums\Landed;

use App\Enums\Concerns\HasOptions;

/** What a shipment charge is spread over the lines by (the engine's AllocationBasis). */
enum AllocationBasis: string
{
    use HasOptions;

    case Value = 'value';
    case Weight = 'weight';
    case Volume = 'volume';
    case Quantity = 'quantity';
}
