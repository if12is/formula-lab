<?php

namespace App\Support\DTOs;

use App\Enums\Assistant\AssistantRequestStatus;

/** The outcome of one question: the text for the user, whether it passed the number guard, and the tools that were called. */
final readonly class AssistantReply
{
    /**
     * @param  list<string>  $tools  Names of the tools called, in order.
     * @param  list<array<string, mixed>>  $proposals  Drafts the person may save (P-07): what the panel posts back to the draft-save action when they confirm.
     * @param  list<array<string, mixed>>  $chips  The engine's figures of this answer (S-08), read from the tool results by AssistantChipBuilder: value, unit, confidence level, source and link.
     * @param  list<array{name: string, status: string}>  $calls  Every tool call of the turn with how it ended (ok, missing, error), in order.
     */
    public function __construct(
        public string $text,
        public AssistantRequestStatus $status,
        public array $tools,
        public array $proposals = [],
        public array $chips = [],
        public array $calls = [],
    ) {}

    /** @return array{reply: string, status: string, tools: list<string>, proposals: list<array<string, mixed>>, chips: list<array<string, mixed>>, calls: list<array{name: string, status: string}>} */
    public function toArray(): array
    {
        return ['reply' => $this->text, 'status' => $this->status->value, 'tools' => $this->tools, 'proposals' => $this->proposals, 'chips' => $this->chips, 'calls' => $this->calls];
    }
}
