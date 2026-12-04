<?php

namespace Database\Factories;

use App\Enums\Confidence;
use App\Enums\StartingPoints\StartingBasis;
use App\Enums\StartingPoints\StartingFormulaStatus;
use App\Models\ProductFamily;
use App\Models\Source;
use App\Models\StartingFormula;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A TEST fixture formula (33.3 + 33.3 + 33.4 = 100): the shares are arithmetic for the tests, not a recommendation, and the
 * test source is not a citation. The shipped data holds no formula like it.
 *
 * @extends Factory<StartingFormula>
 */
class StartingFormulaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $code = 'fixture_'.fake()->unique()->bothify('??##??');

        return [
            'product_family_id' => ProductFamily::factory(),
            'code' => $code,
            'name_ar' => 'تركيبة اختبار (ليست توصية) '.$code,
            'name_en' => 'Test fixture formula (not a recommendation) '.$code,
            'basis' => StartingBasis::WeightWeight,
            'importable' => true,
            'not_importable_reason' => null,
            'lines' => [
                ['role' => 'anionic_surfactant', 'materialClass' => null, 'percent' => '33.3', 'qs' => false],
                ['role' => 'water', 'materialClass' => null, 'percent' => '33.3', 'qs' => false],
                ['role' => 'electrolyte', 'materialClass' => null, 'percent' => '33.4', 'qs' => false],
            ],
            'extra_lines' => [],
            'total_pct' => '100.00000',
            'source_id' => Source::factory(),
            'confidence' => Confidence::L5Reference,
            'locator' => 'test fixture',
            'quote' => 'test fixture quote',
            'note' => null,
            'status' => StartingFormulaStatus::Suggestion,
            'retrieved_on' => '2026-12-04',
        ];
    }
}
