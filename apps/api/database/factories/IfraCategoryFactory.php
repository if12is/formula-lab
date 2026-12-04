<?php

namespace Database\Factories;

use App\Models\IfraCategory;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IfraCategory> */
class IfraCategoryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 99);

        return [
            'code' => (string) $number,
            'group_code' => (string) $number,
            'position' => $number,
            'description' => 'Synthetic test category '.$number,
            'source_url' => 'https://example.test/guidance.pdf',
            'retrieved_at' => '2026-12-04',
            'document_version' => 'SYNTHETIC FIXTURE',
            'confidence' => 'L4_regulatory_db',
            'last_import_id' => ReferenceImport::factory(),
        ];
    }
}
