<?php

namespace Database\Factories;

use App\Models\IfraStandard;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IfraStandard> */
class IfraStandardFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 999);
        $key = sprintf('IFRA_STD_%03d', $number);
        $import = ReferenceImport::factory();

        return [
            'standard_key' => $key,
            'name' => 'Synthetic test ingredient '.$number,
            'cas_numbers' => [],
            'types' => ['restriction'],
            'type_raw' => 'RESTRICTION',
            'amendment' => 51,
            'standard_url' => "https://example.test/{$key}.pdf",
            'overview_url' => 'https://example.test/overview.xlsx',
            'document_version' => 'SYNTHETIC FIXTURE',
            'retrieved_at' => '2026-12-04',
            'confidence' => 'L4_regulatory_db',
            'row_hash' => hash('sha256', $key),
            'first_import_id' => $import,
            'last_import_id' => $import,
        ];
    }
}
