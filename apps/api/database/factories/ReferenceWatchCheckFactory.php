<?php

namespace Database\Factories;

use App\Enums\Confidence;
use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Enums\ReferenceData\ReferenceWatchSource;
use App\Models\ReferenceWatchCheck;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReferenceWatchCheck> */
class ReferenceWatchCheckFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'source_key' => ReferenceWatchSource::CosingPage,
            'source_url' => 'https://example.test/page',
            'trigger' => EtlTrigger::Schedule,
            'outcome' => ReferenceWatchOutcome::Unchanged,
            'confidence' => Confidence::L4RegulatoryDb,
            'checked_at' => now(),
            'http_status' => 200,
            'content_hash' => hash('sha256', fake()->unique()->uuid()),
            'previous_hash' => null,
            'summary' => ['kind' => 'page_text', 'text_length' => 100, 'title' => null],
            'error' => null,
            'synthetic' => false,
        ];
    }
}
