<?php

namespace Database\Factories;

use App\Enums\ReferenceData\CodexStandard;
use App\Enums\ReferenceData\ReviewStatus;
use App\Models\CodexOilValue;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CodexOilValue> SYNTHETIC rows only: the factory invents no Codex value (the numbers are placeholders for tests). */
class CodexOilValueFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $import = ReferenceImport::factory();

        return [
            'standard' => CodexStandard::Cxs210,
            'oil_key' => 'synthetic-oil-'.fake()->unique()->numerify('####'),
            'oil_name' => 'Synthetic test oil',
            'property' => 'sap',
            'unit' => 'synthetic unit',
            'condition_note' => null,
            'min_value' => '1',
            'max_value' => '2',
            'raw_text' => null,
            'source_url' => 'https://example.test/synthetic-fixture',
            'source_page' => 'p. 0',
            'document_version' => 'SYNTHETIC FIXTURE',
            'retrieved_at' => '2026-12-04',
            'confidence' => 'L3_standard',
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
