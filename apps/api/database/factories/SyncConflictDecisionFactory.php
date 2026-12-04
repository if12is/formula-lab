<?php

namespace Database\Factories;

use App\Enums\Sync\SyncResolution;
use App\Models\SyncConflict;
use App\Models\SyncConflictDecision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SyncConflictDecision> */
class SyncConflictDecisionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'sync_conflict_id' => SyncConflict::factory(),
            'decision' => SyncResolution::KeepServer,
            'reason' => 'the server copy was checked',
            'merged_row' => null,
            'user_id' => null,
            'applied' => null,
            'result_version' => null,
        ];
    }
}
