<?php

namespace App\Actions\Assistant\Evals;

use App\Actions\Assistant\RunAssistantTurnAction;
use App\Enums\Assistant\AssistantRequestStatus;
use App\Exceptions\Domain\AssistantException;
use App\Integrations\Anthropic\MessagesClient;
use App\Support\Assistant\Evals\EvalCase;
use App\Support\Assistant\Evals\EvalPlaceholders;
use App\Support\Assistant\Evals\EvalTranscript;
use App\Support\Assistant\Evals\FakeEvalModel;
use App\Support\Assistant\Evals\RecordingMessagesClient;
use App\Support\Assistant\TurnUsage;

/**
 * Asks one eval question through the real assistant turn (prompt, strict tools, engine, number guard) with the given provider, and writes down
 * what happened. A provider failure is a `failed` transcript, never an exception: the eval scores it as a miss and goes on.
 */
final class RunEvalCaseAction
{
    /**
     * @param  array<string, string>  $fixtures
     * @param  string  $consentKey  The eval's own session key; its consent was granted for the fixture rows by the caller.
     */
    public function __invoke(EvalCase $case, array $fixtures, MessagesClient $provider, string $consentKey): EvalTranscript
    {
        if ($provider instanceof FakeEvalModel) {
            $provider->useCase($case, $fixtures);
        }

        $recording = new RecordingMessagesClient($provider);
        app()->instance(MessagesClient::class, $recording);

        $question = (string) EvalPlaceholders::fill($case->question, $fixtures);
        /** @var list<array{role: string, text: string}> $history */
        $history = EvalPlaceholders::fill($case->history, $fixtures);

        try {
            $reply = app(RunAssistantTurnAction::class)($question, $history, new TurnUsage, $consentKey);
            $text = $reply->text;
            $status = $reply->status->value;
        } catch (AssistantException) {
            $text = '';
            $status = AssistantRequestStatus::Failed->value;
        } finally {
            app()->forgetInstance(MessagesClient::class);
        }

        return new EvalTranscript($case->id, $question, $history, $fixtures, $recording->calls(), $text, $status);
    }
}
