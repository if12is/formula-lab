<?php

namespace Database\Factories;

use App\Enums\DataQa\DataQaCheck;
use App\Enums\DataQa\DataQaDecisionKind;
use App\Models\DataQaDecision;
use App\Models\TradeMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DataQaDecision> */
class DataQaDecisionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'fingerprint' => hash('sha256', fake()->unique()->uuid()),
            'trade_material_id' => TradeMaterial::factory(),
            'check' => DataQaCheck::PercentOutOfBounds->value,
            'decision' => DataQaDecisionKind::Reject,
            'user_id' => null,
            'occurred_at' => now(),
            'reason' => 'checked against the supplier sheet',
            'snapshot' => [],
            'applied' => null,
        ];
    }
}
