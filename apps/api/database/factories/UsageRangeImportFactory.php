<?php

namespace Database\Factories;

use App\Models\UsageRangeImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UsageRangeImport> */
class UsageRangeImportFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'dataset' => 'cpdat',
            'source_url' => 'https://example.test/composition.zip',
            'retrieved_at' => '2026-12-04',
            'document_version' => 'SYNTHETIC FIXTURE',
            'file_name' => 'synthetic.zip',
            'file_sha256' => hash('sha256', fake()->unique()->uuid()),
            'file_bytes' => 100,
            'rows_read' => 10,
            'rows_in_scope' => 10,
            'rows_used' => 10,
            'rows_excluded' => [],
            'filters' => [],
        ];
    }
}
