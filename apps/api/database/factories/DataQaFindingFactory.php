<?php

namespace Database\Factories;

use App\Enums\DataQa\DataQaCheck;
use App\Enums\DataQa\DataQaSeverity;
use App\Models\DataQaFinding;
use App\Models\TradeMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DataQaFinding> */
class DataQaFindingFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'trade_material_id' => TradeMaterial::factory(),
            'check' => DataQaCheck::PercentOutOfBounds,
            'severity' => DataQaSeverity::Error,
            'property' => 'active_matter',
            'fingerprint' => hash('sha256', fake()->unique()->uuid()),
            'facts' => ['value' => '105', 'unit' => '%w/w'],
            'refs' => [],
            'fix' => null,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'resolved_at' => null,
        ];
    }
}
