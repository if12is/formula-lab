<?php

namespace Database\Factories;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Etl\EtlTrigger;
use App\Models\EtlRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EtlRun> */
class EtlRunFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'job' => EtlJob::Cosing,
            'trigger' => EtlTrigger::Schedule,
            'status' => EtlRunStatus::Succeeded,
            'failure_reason' => null,
            'summary' => ['datasets' => []],
            'started_at' => now(),
            'finished_at' => now(),
            'duration_ms' => 0,
        ];
    }
}
