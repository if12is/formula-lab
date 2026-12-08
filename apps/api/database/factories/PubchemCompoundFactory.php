<?php

namespace Database\Factories;

use App\Enums\ReferenceData\PubchemLookupStatus;
use App\Models\PubchemCompound;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PubchemCompound> SYNTHETIC rows only (a made-up CAS and compound). */
class PubchemCompoundFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $import = ReferenceImport::factory();

        return [
            'cas' => fake()->unique()->numerify('9#####-##-#'),
            'lookup_status' => PubchemLookupStatus::Found,
            'cid' => fake()->unique()->numberBetween(900000000, 999999999),
            'molecular_formula' => 'C1H1SYN',
            'molecular_weight' => '100.10',
            'iupac_name' => 'synthetic compound',
            'title' => 'Synthetic compound',
            'candidates' => [],
            'substance_id' => null,
            'applied_fields' => [],
            'source_url' => 'https://example.test/synthetic-fixture/pubchem',
            'retrieved_at' => '2026-12-08',
            'confidence' => 'L4_regulatory_db',
            'row_hash' => hash('sha256', (string) fake()->unique()->uuid()),
            'first_import_id' => $import,
            'last_import_id' => $import,
            'removed_at' => null,
        ];
    }
}
