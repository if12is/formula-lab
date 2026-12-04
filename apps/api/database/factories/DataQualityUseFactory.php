<?php

namespace Database\Factories;

use App\Enums\Confidence;
use App\Enums\Quality\DataQualityCalc;
use App\Enums\Quality\UsageStatus;
use App\Enums\Quality\UsageValueKind;
use App\Models\DataQualityRun;
use App\Models\DataQualityUse;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DataQualityUse> */
class DataQualityUseFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'run_id' => DataQualityRun::factory(),
            'calc' => DataQualityCalc::CostReport,
            'family' => 'shampoo',
            'subject_label' => 'F-1',
            'value_kind' => UsageValueKind::Price,
            'entity_label' => 'Material',
            'status' => UsageStatus::Known,
            'confidence' => Confidence::L3Standard,
        ];
    }

    public function unknown(): static
    {
        return $this->state(['status' => UsageStatus::Unknown, 'confidence' => null]);
    }

    public function missing(string $reason = 'cost.price_missing'): static
    {
        return $this->state(['status' => UsageStatus::Missing, 'confidence' => null, 'reason' => $reason]);
    }
}
