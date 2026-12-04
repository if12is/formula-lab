<?php

namespace Database\Factories;

use App\Enums\UsageRanges\UsageRangeLevel;
use App\Models\UsageRange;
use App\Models\UsageRangeImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UsageRange> */
class UsageRangeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $key = 'DTXSID'.fake()->unique()->numberBetween(1000000, 9999999);
        $import = UsageRangeImport::factory();

        return [
            'level' => UsageRangeLevel::Type,
            'puc_general_category' => 'Personal care',
            'puc_product_family' => 'hair styling and care',
            'puc_product_type' => 'shampoo',
            'substance_key' => $key,
            'dtxsid' => $key,
            'cas' => null,
            'substance_name' => 'Synthetic substance '.$key,
            'n_records' => 4,
            'n_documents' => 3,
            'n_sources' => 2,
            'min_percent' => '1',
            'median_percent' => '5',
            'max_percent' => '10',
            'basis' => 'w/w',
            'record_kind' => 'reported',
            'source_url' => 'https://example.test/composition.zip',
            'retrieved_at' => '2026-12-04',
            'confidence' => 'L5_reference',
            'row_hash' => hash('sha256', $key),
            'first_import_id' => $import,
            'last_import_id' => $import,
        ];
    }
}
