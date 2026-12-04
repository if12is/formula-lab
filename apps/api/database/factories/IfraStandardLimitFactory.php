<?php

namespace Database\Factories;

use App\Enums\ReferenceData\IfraLimitKind;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IfraStandardLimit> */
class IfraStandardLimitFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'ifra_standard_id' => IfraStandard::factory(),
            'category_code' => '4',
            'kind' => IfraLimitKind::Limit,
            'limit_percent' => '1.5',
            'raw_text' => null,
        ];
    }
}
