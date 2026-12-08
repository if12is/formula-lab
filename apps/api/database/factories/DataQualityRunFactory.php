<?php

namespace Database\Factories;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Models\DataQualityRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DataQualityRun> */
class DataQualityRunFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => (string) app(EnsureDefaultTenantAction::class)()->getKey(),
            'taken_at' => '2026-12-04 09:00:00+00',
            'engine_version' => '0.1.0',
            'input_hash' => str_repeat('a', 64),
            'uses_count' => 0,
            'formulas_count' => 0,
            'report' => [],
        ];
    }
}
