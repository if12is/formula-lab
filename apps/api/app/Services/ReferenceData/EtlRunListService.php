<?php

namespace App\Services\ReferenceData;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Etl\EtlTrigger;
use App\Http\Filters\ListQuery;
use App\Models\EtlRun;
use Illuminate\Http\Request;

/** V-03: the run history of the `etl:*` commands (scheduled and by hand), newest first. */
final class EtlRunListService
{
    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        return ListQuery::for(EtlRun::query(), $request)
            ->select('job', EtlJob::class, labelKey: 'reference_data.runs.filters.job')
            ->select('status', EtlRunStatus::class, labelKey: 'reference_data.runs.filters.status')
            ->select('trigger', EtlTrigger::class, labelKey: 'reference_data.runs.filters.trigger')
            ->dateRange('started', 'started_at', 'reference_data.runs.filters.started')
            ->sortable(['started' => 'started_at', 'job' => 'job', 'status' => 'status', 'duration' => 'duration_ms'], default: 'started', direction: 'desc', labelPrefix: 'reference_data.runs.sorts')
            ->perPage(10, [10, 25, 50, 100])
            ->paginate(fn (EtlRun $run): array => [
                'id' => $run->getKey(),
                'job' => $run->job->value,
                'job_label' => $run->job->label(),
                'trigger' => $run->trigger->value,
                'trigger_label' => $run->trigger->label(),
                'status' => $run->status->value,
                'status_label' => $run->status->label(),
                'started_at' => $run->started_at->toDateTimeString(),
                'duration_ms' => $run->duration_ms,
                'failure_reason' => $run->failure_reason,
                'skipped' => $run->summary['skipped'] ?? null,
                'datasets' => count($run->summary['datasets'] ?? []),
                'rows_new' => array_sum(array_column($run->summary['datasets'] ?? [], 'rows_new')),
                'rows_changed' => array_sum(array_column($run->summary['datasets'] ?? [], 'rows_changed')),
                'rows_removed' => array_sum(array_column($run->summary['datasets'] ?? [], 'rows_removed')),
            ]);
    }

    /** @return list<array{job: string, label: string, frequency: string, at: string, day: int|null}> What the scheduler runs and when (config/reference_data.php). */
    public function schedule(): array
    {
        return array_map(function (EtlJob $job): array {
            $config = (array) config('reference_data.schedule.'.$job->configKey());

            return ['job' => $job->value, 'label' => $job->label(), 'frequency' => (string) $config['frequency'], 'at' => (string) $config['at'], 'day' => $config['day'] ?? null, 'max_age_hours' => (int) $config['max_age_hours']];
        }, EtlJob::scheduled());
    }
}
