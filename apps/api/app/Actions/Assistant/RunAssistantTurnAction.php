<?php

namespace App\Actions\Assistant;

use App\Enums\Assistant\AssistantRequestStatus;
use App\Exceptions\Domain\AssistantException;
use App\Integrations\Anthropic\MessageResponse;
use App\Integrations\Anthropic\MessagesClient;
use App\Services\Assistant\AssistantConsentService;
use App\Support\Assistant\AssistantChipBuilder;
use App\Support\Assistant\AssistantPayload;
use App\Support\Assistant\AssistantPrompt;
use App\Support\Assistant\AssistantToolRegistry;
use App\Support\Assistant\NumberGuard;
use App\Support\Assistant\ToolContext;
use App\Support\Assistant\TurnUsage;
use App\Support\DTOs\AssistantReply;

/**
 * One question to the assistant: the model <-> tool conversation, then the number guard on the final text (P-04). A reply with a
 * number that is neither the user's nor a tool's of this turn is sent back to the model (at most `guard.max_retries` times) and, if
 * it never comes clean, replaced by the safe fallback message, which has no number in it.
 */
final class RunAssistantTurnAction
{
    public function __construct(
        private readonly MessagesClient $client,
        private readonly AssistantToolRegistry $tools,
        private readonly NumberGuard $guard,
        private readonly ExecuteAssistantToolAction $executeTool,
        private readonly AssistantConsentService $consent,
        private readonly AssistantChipBuilder $chips,
    ) {}

    /**
     * @param  list<array{role: string, text: string}>  $history  Earlier messages of the conversation, oldest first.
     * @param  string|null  $consentKey  The browser session whose privacy consent applies (P-10).
     *
     * @throws AssistantException When the provider fails or the model keeps calling tools past the limit.
     */
    public function __invoke(string $question, array $history, TurnUsage $usage, ?string $consentKey = null): AssistantReply
    {
        $history = $this->consentedHistory($history, $consentKey);
        $messages = array_map(fn (array $message): array => ['role' => $message['role'], 'content' => $message['text']], $history);
        $messages[] = ['role' => 'user', 'content' => $question];

        $userTexts = [$question, ...array_column(array_filter($history, fn (array $message): bool => $message['role'] === 'user'), 'text')];
        $identifierKeys = (array) config('assistant.guard.identifier_keys');
        $userNumbers = $this->guard->collect($userTexts);
        $context = new ToolContext($consentKey, $userTexts);
        $toolsUsed = [];
        $calls = [];
        $toolRounds = 0;
        $maxRounds = (int) config('assistant.max_tool_rounds');
        $maxRetries = (int) config('assistant.guard.max_retries');

        while (true) {
            $response = $this->client->create($this->payload($messages));
            $usage->apiCalls++;
            $usage->inputTokens += $response->inputTokens;
            $usage->outputTokens += $response->outputTokens;
            $usage->cacheCreationInputTokens += $response->cacheCreationInputTokens;
            $usage->cacheReadInputTokens += $response->cacheReadInputTokens;

            if ($response->toolUses() !== []) {
                if (++$toolRounds > $maxRounds) {
                    throw AssistantException::toolRoundsExceeded($maxRounds);
                }
                $messages[] = $response->assistantMessage();
                $messages[] = ['role' => 'user', 'content' => $this->runTools($response, $userNumbers, $context, $usage, $toolsUsed, $calls)];

                continue;
            }

            $reply = $response->text();
            $violations = $reply === '' ? [] : $this->guard->violations($reply, $userNumbers + $this->guard->collect($context->results(), $identifierKeys));
            if ($reply !== '' && $violations === []) {
                return new AssistantReply($reply, AssistantRequestStatus::Answered, $toolsUsed, $this->proposals($context), $this->chips->build($context), $calls);
            }

            if ($reply === '' || $usage->guardRetries >= $maxRetries) {
                // The model's wording was refused, but the figures the tools returned are still the engine's: the chips stay.
                return new AssistantReply(__('assistant.fallback_message', [], AssistantPrompt::LOCALE), AssistantRequestStatus::Fallback, $toolsUsed, [], $this->chips->build($context), $calls);
            }

            $usage->guardRetries++;
            $messages[] = $response->assistantMessage();
            $messages[] = ['role' => 'user', 'content' => __('assistant.guard_retry', ['numbers' => implode(', ', $violations)], AssistantPrompt::LOCALE)];
        }
    }

    /**
     * The draft the person may save from this answer (P-07): read from the tool's own result, never from the model's text, and only offered; saving
     * is the person's click on the panel (the existing draft-save action).
     *
     * @return list<array<string, mixed>>
     */
    private function proposals(ToolContext $context): array
    {
        $proposal = $context->latest('optimize_tier')['data']['draftProposal'] ?? null;

        return is_array($proposal) ? [$proposal] : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<string, mixed>
     */
    private function payload(array $messages): array
    {
        return [
            'model' => (string) config('assistant.model'),
            'max_tokens' => (int) config('assistant.max_output_tokens'),
            ...AssistantPayload::sampling(),
            'system' => AssistantPayload::system(AssistantPrompt::system()),
            'tools' => AssistantPayload::tools($this->tools->definitions()),
            'messages' => $messages,
        ];
    }

    /**
     * Earlier assistant replies may hold formula content from a time the session had consented. Without an active consent they are not sent
     * again (what the user typed still is: it is theirs).
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return list<array{role: string, text: string}>
     */
    private function consentedHistory(array $history, ?string $consentKey): array
    {
        if ($this->consent->state($consentKey)->granted()) {
            return $history;
        }

        return array_values(array_filter($history, fn (array $message): bool => $message['role'] === 'user'));
    }

    /**
     * @param  array<string, true>  $userNumbers
     * @param  list<string>  $toolsUsed
     * @param  list<array{name: string, status: string}>  $calls
     * @return list<array<string, mixed>>
     */
    private function runTools(MessageResponse $response, array $userNumbers, ToolContext $context, TurnUsage $usage, array &$toolsUsed, array &$calls): array
    {
        $blocks = [];
        foreach ($response->toolUses() as $use) {
            $usage->toolCalls++;
            $toolsUsed[] = $use['name'];
            $outcome = ($this->executeTool)($use['id'], $use['name'], $use['input'], $userNumbers, $context);
            $calls[] = ['name' => $use['name'], 'status' => $outcome['status']];
            $blocks[] = ['type' => 'tool_result', 'tool_use_id' => $use['id'], 'content' => $outcome['content'], ...($outcome['is_error'] ? ['is_error' => true] : [])];
        }

        return $blocks;
    }
}
