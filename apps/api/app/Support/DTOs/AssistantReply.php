<?php

namespace App\Support\DTOs;

use App\Enums\Assistant\AssistantRequestStatus;

/** The outcome of one question: the text for the user, whether it passed the number guard, and the tools that were called. */
final readonly class AssistantReply
{
    /**
     * @param  list<string>  $tools  Names of the tools called, in order.
     * @param  list<array<string, mixed>>  $proposals  Drafts the person may save (P-07): what the panel posts back to the draft-save action when they confirm.
     */
    public function __construct(
        public string $text,
        public AssistantRequestStatus $status,
        public array $tools,
        public array $proposals = [],
    ) {}

    /** @return array{reply: string, status: string, tools: list<string>, proposals: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return ['reply' => $this->text, 'status' => $this->status->value, 'tools' => $this->tools, 'proposals' => $this->proposals];
    }
}
