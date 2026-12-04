<?php

namespace App\Enums\Quality;

use App\Enums\Concerns\HasOptions;

/** X-01: which real calculation read a value (the four whose inputs carry a confidence level). */
enum DataQualityCalc: string
{
    use HasOptions;

    case CostReport = 'cost_report';
    case Compliance = 'compliance';
    case FormulaVersion = 'formula_version';
    case BatchActualCost = 'batch_actual_cost';

    /** Whether what the calculation reads is cost data (U-07): a role without the cost group is not shown it. */
    public function isCostData(): bool
    {
        return $this !== self::Compliance;
    }
}
