<?php

namespace Database\Factories;

use App\Enums\Confidence;
use App\Enums\StartingPoints\StartingBasis;
use App\Models\ProductFamily;
use App\Models\Source;
use App\Models\StartingPoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test rows only: the numbers are arbitrary and carry the test source, never a real citation.
 *
 * @extends Factory<StartingPoint>
 */
class StartingPointFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'product_family_id' => ProductFamily::factory(),
            'range_key' => 'test-'.fake()->unique()->bothify('??##??'),
            'role' => 'preservative',
            'material_class' => 'Test preservative',
            'context' => 'all',
            'basis' => StartingBasis::WeightWeight,
            'min_pct' => null,
            'typical_pct' => null,
            'max_pct' => '1.00000',
            'source_id' => Source::factory(),
            'confidence' => Confidence::L5Reference,
            'locator' => 'test fixture, row 1',
            'quote' => 'test fixture quote',
            'note' => null,
            'derived' => false,
            'retrieved_on' => '2026-12-04',
        ];
    }
}
