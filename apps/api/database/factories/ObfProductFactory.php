<?php

namespace Database\Factories;

use App\Models\ObfProduct;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ObfProduct> SYNTHETIC rows only. */
class ObfProductFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $import = ReferenceImport::factory();
        $code = 'SYN'.fake()->unique()->numerify('##########');

        return [
            'code' => $code,
            'name' => 'Synthetic test product',
            'brand' => 'Synthetic Brand',
            'brands_raw' => 'Synthetic Brand',
            'category' => 'en:synthetic-category',
            'categories' => ['en:synthetic-category'],
            'countries' => ['en:egypt'],
            'ingredients_text' => null,
            'ingredient_count' => 0,
            'source_url' => 'https://example.test/synthetic-fixture/'.$code,
            'source_modified_on' => null,
            'retrieved_at' => '2026-12-06',
            'confidence' => 'L6_community',
            'row_hash' => hash('sha256', (string) fake()->unique()->uuid()),
            'first_import_id' => $import,
            'last_import_id' => $import,
            'removed_at' => null,
        ];
    }
}
