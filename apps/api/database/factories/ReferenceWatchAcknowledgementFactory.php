<?php

namespace Database\Factories;

use App\Models\ReferenceWatchAcknowledgement;
use App\Models\ReferenceWatchCheck;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReferenceWatchAcknowledgement> */
class ReferenceWatchAcknowledgementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'reference_watch_check_id' => ReferenceWatchCheck::factory(),
            'user_id' => null,
            'acknowledged_at' => now(),
            'note' => null,
        ];
    }
}
