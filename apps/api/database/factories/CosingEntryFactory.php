<?php

namespace Database\Factories;

use App\Enums\ReferenceData\CosingAnnex;
use App\Models\CosingEntry;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CosingEntry> */
class CosingEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $ref = (string) fake()->unique()->numberBetween(1, 9999);
        $import = ReferenceImport::factory();

        return [
            'annex' => CosingAnnex::III,
            'ref_number' => $ref,
            'entry_key' => $ref.':'.fake()->unique()->bothify('############'),
            'chemical_name' => 'Synthetic test substance '.$ref,
            'inci_name' => 'SYNTHETIC TEST SUBSTANCE '.$ref,
            'cas_raw' => null,
            'cas_numbers' => [],
            'document_version' => 'SYNTHETIC FIXTURE',
            'source_url' => 'https://example.test/synthetic-fixture',
            'retrieved_at' => '2026-12-04',
            'confidence' => 'L4_regulatory_db',
            'row_hash' => hash('sha256', $ref),
            'first_import_id' => $import,
            'last_import_id' => $import,
        ];
    }
}
