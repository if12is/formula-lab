<?php

namespace App\Actions\Etl;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Etl\EtlTrigger;
use App\Models\EtlRun;
use App\Support\Clock\Clock;
use Carbon\CarbonImmutable;

/** Appends one etl_runs row; the finish time and the duration come from the injected clock. */
final class RecordEtlRunAction
{
    public function __construct(private readonly Clock $clock) {}

    /** @param  array<string, mixed>|null  $summary */
    public function __invoke(EtlJob $job, EtlTrigger $trigger, EtlRunStatus $status, CarbonImmutable $startedAt, ?array $summary = null, ?string $failureReason = null): EtlRun
    {
        $finishedAt = $this->clock->now();

        return EtlRun::query()->create([
            'job' => $job,
            'trigger' => $trigger,
            'status' => $status,
            'failure_reason' => $failureReason,
            'summary' => $summary,
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
            'duration_ms' => max(0, (int) round($startedAt->diffInMilliseconds($finishedAt, false))),
        ]);
    }
}
