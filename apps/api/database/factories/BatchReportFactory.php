<?php

namespace Database\Factories;

use App\Models\BatchReport;
use App\Models\ProductionBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BatchReport> */
class BatchReportFactory extends Factory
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
            'report_hash' => hash('sha256', fake()->unique()->uuid()),
            'input_hash' => hash('sha256', fake()->unique()->uuid()),
            'output_hash' => hash('sha256', fake()->unique()->uuid()),
            'engine_version' => '0.1.0',
            'dataset_version' => 'ds-test',
            'draft' => false,
            'request' => [],
            'report' => [],
            'issued_at' => '2026-12-01 10:00:00+00',
        ];
    }
}
