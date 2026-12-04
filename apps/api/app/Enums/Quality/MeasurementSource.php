<?php

namespace App\Enums\Quality;

use App\Enums\Concerns\HasOptions;

/** W-03: where a measured figure came from. */
enum MeasurementSource: string
{
    use HasOptions;

    case CostReport = 'cost_report';
    case BatchRecord = 'batch_record';
    case MonotonicClock = 'monotonic_clock';
}
