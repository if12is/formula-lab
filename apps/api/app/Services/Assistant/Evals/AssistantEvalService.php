<?php

namespace App\Services\Assistant\Evals;

use App\Actions\Assistant\Evals\RunEvalCaseAction;
use App\Actions\Assistant\Evals\ScoreEvalCaseAction;
use App\Enums\Assistant\AssistantDataCategory;
use App\Exceptions\Domain\AssistantEvalException;
use App\Integrations\Anthropic\MessagesClient;
use App\Services\Assistant\AssistantConsentService;
use App\Support\Assistant\Evals\EvalCase;
use App\Support\Assistant\Evals\EvalFixtureBuilder;
use App\Support\Assistant\Evals\EvalReport;
use App\Support\Assistant\Evals\EvalTranscript;
use Illuminate\Support\Facades\DB;

/**
 * The assistant eval (P-09): asks every case of the set through the real assistant turn with a chosen provider, or takes recorded transcripts,
 * and scores them. Asking happens on fixture rows built inside a transaction that is always rolled back, so a run leaves nothing in the database.
 */
final class AssistantEvalService
{
    /** The eval's own browser-session key: the fixture rows are synthetic, so it consents to every category for them. */
    private const CONSENT_KEY = 'assistant-eval';

    public function __construct(
        private readonly EvalFixtureBuilder $fixtures,
        private readonly RunEvalCaseAction $runCase,
        private readonly ScoreEvalCaseAction $scoreCase,
        private readonly AssistantConsentService $consent,
    ) {}

    /**
     * @param  list<EvalCase>  $cases
     * @return list<EvalTranscript>
     */
    public function ask(array $cases, MessagesClient $provider): array
    {
        DB::beginTransaction();

        try {
            $fixtures = $this->fixtures->build();
            $this->consent->grant(self::CONSENT_KEY, AssistantDataCategory::cases());

            return array_map(fn (EvalCase $case): EvalTranscript => ($this->runCase)($case, $fixtures, $provider, self::CONSENT_KEY), $cases);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @param  list<EvalCase>  $cases
     * @param  array<string, mixed>  $meta  The `meta` of the cases file: markers and pass thresholds.
     * @param  array<string, EvalTranscript>  $transcripts  By case id.
     *
     * @throws AssistantEvalException When a case has no transcript.
     */
    public function score(array $cases, array $meta, array $transcripts, string $mode, string $source, bool $liveModelExercised): EvalReport
    {
        $verdicts = [];
        foreach ($cases as $case) {
            $transcript = $transcripts[$case->id] ?? throw AssistantEvalException::noTranscript($case->id);
            $verdicts[] = ($this->scoreCase)($case, $transcript, ['refuse' => (array) $meta['markers']['refuse'], 'unknown' => (array) $meta['markers']['unknown']]);
        }

        return new EvalReport(
            $mode,
            $source,
            $liveModelExercised,
            $verdicts,
            (int) ($meta['min_pct'] ?? 100),
            array_map('intval', (array) ($meta['group_min_pct'] ?? [])),
        );
    }
}
