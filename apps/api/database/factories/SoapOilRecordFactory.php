<?php

namespace Database\Factories;

use App\Enums\ReferenceData\SoapOilCategory;
use App\Models\ReferenceImport;
use App\Models\SoapOilRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SoapOilRecord> SYNTHETIC rows only (a made-up oil and made-up numbers). */
class SoapOilRecordFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $import = ReferenceImport::factory();
        $key = 'synthetic-soap-oil-'.fake()->unique()->numerify('####');

        return [
            'oil_key' => $key,
            'name' => 'Synthetic soap oil',
            'category' => SoapOilCategory::Oil,
            'inci' => null,
            'aliases' => [],
            'cas' => [],
            'sap_min' => null,
            'sap_typical' => null,
            'sap_max' => null,
            'iodine_min' => null,
            'iodine_typical' => null,
            'iodine_max' => null,
            'fatty_acids' => [],
            'disputed_note' => null,
            'not_for_soap_note' => null,
            'primary_publisher' => 'Synthetic publisher',
            'primary_document' => null,
            'primary_url' => null,
            'primary_date' => null,
            'primary_is_codex' => false,
            'source_url' => 'https://example.test/synthetic-fixture/'.$key,
            'retrieved_at' => '2026-12-08',
            'confidence' => 'L6_community',
            'row_hash' => hash('sha256', (string) fake()->unique()->uuid()),
            'first_import_id' => $import,
            'last_import_id' => $import,
            'removed_at' => null,
        ];
    }
}
