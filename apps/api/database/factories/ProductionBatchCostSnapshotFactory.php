<?php

namespace Database\Factories;

use App\Models\ProductionBatch;
use App\Models\ProductionBatchCostSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductionBatchCostSnapshot> */
class ProductionBatchCostSnapshotFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $batch = fn (array $attributes): ProductionBatch => ProductionBatch::query()->with('formulaVersion')->findOrFail($attributes['production_batch_id']);

        return [
            'production_batch_id' => ProductionBatch::factory()->completed(),
            'tenant_id' => fn (array $attributes): string => $batch($attributes)->tenant_id,
            'formula_id' => fn (array $attributes): string => $batch($attributes)->formulaVersion->formula_id,
            'formula_version_id' => fn (array $attributes): string => $batch($attributes)->formula_version_id,
            'production_date' => '2026-11-25',
            'window_from' => '2026-05-29',
            'window_to' => '2026-11-25',
            'allow_quote_fallback' => false,
            'threshold_pct' => null,
            'has_gaps' => false,
            'total_cost' => '5116',
            'per_unit_cost' => '5.116',
            'calculated_unit_cost' => '5',
            'variance_amount' => '116',
            'variance_pct' => '2.320',
            'variance_direction' => 'over',
            'verdict' => null,
            'input' => [],
            'report' => [],
            'context' => [],
            'input_hash' => hash('sha256', fake()->unique()->uuid()),
            'output_hash' => hash('sha256', fake()->unique()->uuid()),
            'engine_version' => '0.1.0',
            'computed_by' => null,
        ];
    }
}
