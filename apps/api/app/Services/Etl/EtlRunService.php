<?php

namespace App\Services\Etl;

use App\Actions\Etl\RecordEtlRunAction;
use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Etl\EtlTrigger;
use App\Models\EtlRun;
use App\Support\Clock\Clock;
use App\Support\Etl\EtlRunContext;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * V-03: runs an `etl:*` job under a lock (the scheduler and a person can never run the same job at once) and leaves a row in etl_runs whatever happens:
 * succeeded, failed (with the reason) or skipped (the lock was taken, or the source is not configured). The run's work is the callback; it reports what it
 * did to the context it is given. The monitoring self-check reads this history (CheckEtlRunsAction).
 */
final class EtlRunService
{
    public function __construct(private readonly Clock $clock, private readonly RecordEtlRunAction $record) {}

    /**
     * @param  callable(EtlRunContext): void  $work
     * @return EtlRun The row that was appended.
     */
    public function track(EtlJob $job, EtlTrigger $trigger, callable $work): EtlRun
    {
        $startedAt = $this->clock->now();
        $context = new EtlRunContext;
        $lock = Cache::lock('etl-run:'.$job->value, (int) config('reference_data.schedule.lock_minutes') * 60);

        if (! $lock->get()) {
            $context->skip('locked');

            return ($this->record)($job, $trigger, EtlRunStatus::Skipped, $startedAt, $context->summary());
        }

        try {
            $work($context);
        } catch (Throwable $exception) {
            $context->failure($exception::class.': '.$exception->getMessage());
        } finally {
            $lock->release();
        }

        $status = match (true) {
            $context->hasFailures() => EtlRunStatus::Failed,
            $context->skipReason() !== null => EtlRunStatus::Skipped,
            default => EtlRunStatus::Succeeded,
        };

        return ($this->record)($job, $trigger, $status, $startedAt, $context->summary(), $context->hasFailures() ? implode(' | ', $context->failures()) : null);
    }
}
