<?php

namespace App\Enums\DataQa;

use App\Enums\Concerns\HasOptions;

/** The checks of the data cleaning assistant (P-06); the codes are the engine's (packages/engine/src/data-qa). */
enum DataQaCheck: string
{
    use HasOptions;

    case SapOutsideRange = 'sap_outside_range';
    case SapRangeUnknown = 'sap_range_unknown';
    case SapUnitMismatch = 'sap_unit_mismatch';
    case PercentOutOfBounds = 'percent_out_of_bounds';
    case CompositionOver100 = 'composition_over_100';
    case CompositionCompleteNot100 = 'composition_complete_not_100';
    case PriceUnitConversionMissing = 'price_unit_conversion_missing';
    case PriceUnitSlip = 'price_unit_slip';
}
