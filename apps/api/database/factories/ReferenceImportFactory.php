<?php

namespace Database\Factories;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReferenceImport> */
class ReferenceImportFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'dataset' => ReferenceDataset::IfraStandards,
            'source_url' => 'https://example.test/synthetic-fixture',
            'retrieved_at' => '2026-12-04',
            'document_version' => 'SYNTHETIC FIXTURE',
            'file_name' => 'fixture.csv',
            'file_sha256' => hash('sha256', (string) fake()->unique()->numerify('fixture-########')),
            'file_bytes' => 100,
            'gaps' => [],
            'report' => [],
        ];
    }
}
