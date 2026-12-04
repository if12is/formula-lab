<?php

namespace Database\Factories;

use App\Models\IfraProductType;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IfraProductType> */
class IfraProductTypeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $text = 'Synthetic test product type '.fake()->unique()->numerify('####');
        $import = ReferenceImport::factory();

        return [
            'category_code' => '4',
            'product_type' => $text,
            'product_type_hash' => sha1($text),
            'source_url' => 'https://example.test/guidance.pdf',
            'retrieved_at' => '2026-12-04',
            'document_version' => 'SYNTHETIC FIXTURE',
            'confidence' => 'L4_regulatory_db',
            'first_import_id' => $import,
            'last_import_id' => $import,
        ];
    }
}
