<?php

namespace App\Enums\Quality;

use App\Enums\Concerns\HasOptions;

/** W-03: what was measured. The unit of each is fixed here so a row never has to say what its number is. */
enum MeasurementKind: string
{
    use HasOptions;

    case OptimizerCostBefore = 'optimizer_cost_before';
    case OptimizerCostAfter = 'optimizer_cost_after';
    case BatchWastePct = 'batch_waste_pct';
    case BatchYieldPct = 'batch_yield_pct';
    case BatchCalcMs = 'batch_calc_ms';

    public function unit(): string
    {
        return match ($this) {
            self::OptimizerCostBefore, self::OptimizerCostAfter => 'EGP/kg',
            self::BatchWastePct, self::BatchYieldPct => '%',
            self::BatchCalcMs => 'ms',
        };
    }

    /** Whether the figure is a cost (U-07 cost group). */
    public function isCostData(): bool
    {
        return $this === self::OptimizerCostBefore || $this === self::OptimizerCostAfter;
    }
}
