<?php

namespace App\Console\Commands\Concerns;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Etl\EtlTrigger;
use App\Services\Etl\EtlRunService;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\Etl\EtlRunContext;

/**
 * Makes an `etl:*` command leave a run in etl_runs (V-03), under a lock. The command's own work goes in the callback passed to trackEtlRun; inside it
 * printResult() / failEtl() / skipEtl() feed the run's summary. A command that takes `--scheduled` is recorded as run by the scheduler.
 */
trait TracksEtlRun
{
    private ?EtlRunContext $etlContext = null;

    /** @param  callable(): int  $body  Returns the exit code the work would give on its own. */
    protected function trackEtlRun(EtlJob $job, callable $body): int
    {
        $trigger = $this->hasOption('scheduled') && $this->option('scheduled') ? EtlTrigger::Schedule : EtlTrigger::Manual;
        $exit = self::SUCCESS;

        $run = app(EtlRunService::class)->track($job, $trigger, function (EtlRunContext $context) use ($body, &$exit): void {
            $this->etlContext = $context;
            $exit = $body();
        });

        $this->etlContext = null;

        if ($run->status === EtlRunStatus::Skipped && $run->summary['skipped'] === 'locked') {
            $this->warn(__('reference_data.command.locked', ['job' => $job->value]));
        }

        if ($run->status === EtlRunStatus::Failed && $exit === self::SUCCESS) {
            $this->error((string) $run->failure_reason);
        }

        return $run->status === EtlRunStatus::Failed ? self::FAILURE : $exit;
    }

    protected function failEtl(string $message): void
    {
        $this->error($message);
        $this->etlContext?->failure($message);
    }

    protected function skipEtl(string $reason, string $message): void
    {
        $this->line($message);
        $this->etlContext?->skip($reason);
    }

    protected function recordEtlResult(ReferenceImportResult $result): void
    {
        $this->etlContext?->result($result);
    }

    protected function etlExitCode(): int
    {
        return $this->etlContext?->hasFailures() ? self::FAILURE : self::SUCCESS;
    }
}
