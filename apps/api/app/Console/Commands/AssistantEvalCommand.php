<?php

namespace App\Console\Commands;

use App\Exceptions\Domain\AssistantEvalException;
use App\Integrations\Anthropic\HttpMessagesClient;
use App\Integrations\Anthropic\MessagesClient;
use App\Services\Assistant\Evals\AssistantEvalService;
use App\Support\Assistant\Evals\EvalCase;
use App\Support\Assistant\Evals\EvalCaseLoader;
use App\Support\Assistant\Evals\EvalReport;
use App\Support\Assistant\Evals\EvalTranscript;
use App\Support\Assistant\Evals\EvalTranscriptStore;
use App\Support\Assistant\Evals\FakeEvalModel;
use Illuminate\Console\Command;

/**
 * Runs the assistant eval set (P-09). Three modes:
 *  - replay (default): scores recorded transcripts. No model is called and no database row is read; the report says so.
 *  - fake: runs the questions through the real assistant turn and tools with a scripted stand-in (--policy=reference|sloppy). Exercises the harness, not a model.
 *  - live: the same with the real provider (needs ANTHROPIC_API_KEY on the server). The only mode that tests a model.
 * Exit code: 0 passed, 1 below the thresholds, 2 the run itself could not be done.
 */
class AssistantEvalCommand extends Command
{
    protected $signature = 'assistant:eval
        {--mode=replay : replay, fake or live}
        {--policy=reference : the scripted policy of --mode=fake (reference or sloppy)}
        {--cases= : the cases file (default: config assistant.evals.cases_path)}
        {--transcripts= : the transcripts file replay scores (default: config assistant.evals.transcripts_path)}
        {--record= : write the transcripts of a fake or live run to this file}
        {--group=* : only these groups}
        {--json : print the report as JSON}';

    protected $description = 'Score the assistant against the eval set: replay recorded transcripts, or run it with the scripted fake or the live model.';

    public function handle(EvalCaseLoader $loader, EvalTranscriptStore $store, AssistantEvalService $evals): int
    {
        try {
            $set = $loader->load((string) ($this->option('cases') ?: config('assistant.evals.cases_path')));
            $groups = array_filter((array) $this->option('group'));
            $cases = array_values(array_filter($set['cases'], fn (EvalCase $case): bool => $groups === [] || in_array($case->group, $groups, true)));
            [$transcripts, $source, $live] = $this->transcripts($this->mode(), $cases, $set, $store, $evals);
            $report = $evals->score($cases, $set['meta'], $transcripts, $this->mode(), $source, $live);
        } catch (AssistantEvalException $exception) {
            $this->components->error($exception->getMessage());

            return 2;
        }

        $this->option('json') ? $this->line((string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) : $this->print($report);

        return $report->passed() ? self::SUCCESS : self::FAILURE;
    }

    private function mode(): string
    {
        return (string) $this->option('mode');
    }

    /**
     * @param  list<EvalCase>  $cases
     * @param  array{meta: array<string, mixed>, cases: list<EvalCase>, sha: string}  $set
     * @return array{0: array<string, EvalTranscript>, 1: string, 2: bool} Transcripts by case id, where they came from, and whether a live model made them in this run.
     *
     * @throws AssistantEvalException
     */
    private function transcripts(string $mode, array $cases, array $set, EvalTranscriptStore $store, AssistantEvalService $evals): array
    {
        if ($mode === 'replay') {
            $recorded = $store->read((string) ($this->option('transcripts') ?: config('assistant.evals.transcripts_path')));
            if (($recorded['meta']['casesSha256'] ?? null) !== $set['sha']) {
                $this->components->warn(__('assistant_eval.stale_transcripts'));
            }

            return [$recorded['transcripts'], (string) ($recorded['meta']['source'] ?? 'unknown'), false];
        }

        if ($mode === 'fake') {
            $policy = (string) $this->option('policy');
            $provider = new FakeEvalModel($policy === FakeEvalModel::SLOPPY ? FakeEvalModel::SLOPPY : FakeEvalModel::REFERENCE);
            $source = 'fake:'.($policy === FakeEvalModel::SLOPPY ? FakeEvalModel::SLOPPY : FakeEvalModel::REFERENCE);
            $live = false;
        } elseif ($mode === 'live') {
            $key = config('assistant.provider.api_key');
            if (! is_string($key) || $key === '') {
                throw AssistantEvalException::liveNeedsKey();
            }
            $provider = new HttpMessagesClient;
            $source = 'live:'.config('assistant.model');
            $live = true;
        } else {
            throw AssistantEvalException::unknownMode($mode);
        }

        /** @var MessagesClient $provider */
        $asked = $evals->ask($cases, $provider);
        if ($this->option('record')) {
            $store->write((string) $this->option('record'), $source, $set['sha'], $asked);
        }

        $byId = [];
        foreach ($asked as $transcript) {
            $byId[$transcript->caseId] = $transcript;
        }

        return [$byId, $source, $live];
    }

    private function print(EvalReport $report): void
    {
        $this->newLine();
        $report->liveModelExercised
            ? $this->components->info(__('assistant_eval.banner.live', ['source' => $report->source]))
            : $this->components->warn(__('assistant_eval.banner.not_live', ['mode' => $report->mode, 'source' => $report->source]));

        $this->table(
            [__('assistant_eval.table.group'), __('assistant_eval.table.passed'), __('assistant_eval.table.total'), __('assistant_eval.table.min_pct'), __('assistant_eval.table.status')],
            array_map(fn (string $name, array $group): array => [
                $name, $group['passed'], $group['total'], $group['min_pct'], __($group['ok'] ? 'assistant_eval.table.ok' : 'assistant_eval.table.below'),
            ], array_keys($report->groups()), $report->groups()),
        );

        foreach ($report->failed() as $verdict) {
            $this->line('  '.$verdict->caseId.': '.implode(', ', array_map(fn (string $code): string => __("assistant_eval.failure.{$code}"), $verdict->failures)));
        }

        $line = __('assistant_eval.summary', ['passed' => $report->passedCount(), 'total' => $report->total(), 'min' => $report->minPct]);
        $report->passed() ? $this->components->info($line) : $this->components->error($line);
        if (! $report->liveModelExercised) {
            $this->components->warn(__('assistant_eval.not_a_model_score'));
        }
    }
}
