<?php

namespace Database\Factories;

use App\Enums\ReferenceData\FrameLimitKind;
use App\Models\FrameFormulationLimit;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FrameFormulationLimit> SYNTHETIC rows only: the factory invents no UK frame-formulation value (names and numbers are placeholders for tests). */
class FrameFormulationLimitFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $import = ReferenceImport::factory();

        return [
            'category_code' => '99',
            'category_name' => 'Synthetic category',
            'formulation_code' => '99.'.fake()->unique()->numberBetween(1, 9999),
            'formulation_name' => 'Synthetic test formulation',
            'formulation_number_raw' => '99.1 - 2000',
            'position' => 1,
            'ingredient' => 'Synthetic ingredient class '.fake()->unique()->numerify('####'),
            'examples' => null,
            'limit_kind' => FrameLimitKind::Max,
            'max_percent' => '1',
            'max_raw' => '1',
            'max_header' => 'Maximum concentration (% w/w)',
            'basis' => 'w/w',
            'source_url' => 'https://example.test/synthetic-fixture',
            'document_version' => 'SYNTHETIC FIXTURE',
            'retrieved_at' => '2026-12-04',
            'confidence' => 'L4_regulatory_db',
            'row_hash' => hash('sha256', (string) fake()->unique()->uuid()),
            'first_import_id' => $import,
            'last_import_id' => $import,
            'removed_at' => null,
        ];
    }
}
