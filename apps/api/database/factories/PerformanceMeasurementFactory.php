<?php

namespace Database\Factories;

use App\Enums\Quality\MeasurementKind;
use App\Enums\Quality\MeasurementSource;
use App\Models\PerformanceMeasurement;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PerformanceMeasurement> */
class PerformanceMeasurementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'kind' => MeasurementKind::BatchCalcMs,
            'value' => '12.5',
            'unit' => 'ms',
            'source_kind' => MeasurementSource::MonotonicClock,
            'context' => [],
            'measured_at' => '2026-12-04 09:00:00+00',
        ];
    }
}
