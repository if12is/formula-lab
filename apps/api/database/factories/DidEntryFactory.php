<?php

namespace Database\Factories;

use App\Enums\ReferenceData\ReviewStatus;
use App\Models\DidEntry;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DidEntry> SYNTHETIC rows only. */
class DidEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $import = ReferenceImport::factory();

        return [
            'did_number' => 'SYN-'.fake()->unique()->numerify('####'),
            'name' => 'Synthetic test ingredient',
            'cas_raw' => null,
            'cas_numbers' => [],
            'ec_raw' => null,
            'parameters' => [],
            'source_url' => 'https://example.test/synthetic-fixture',
            'document_version' => 'SYNTHETIC FIXTURE',
            'retrieved_at' => '2026-12-04',
            'confidence' => 'L4_regulatory_db',
            'extracted_by' => 'synthetic',
            'reviewed_by' => null,
            'reviewed_on' => null,
            'review_status' => ReviewStatus::NeedsReview,
            'row_hash' => hash('sha256', (string) fake()->unique()->uuid()),
            'first_import_id' => $import,
            'last_import_id' => $import,
            'removed_at' => null,
        ];
    }
}
