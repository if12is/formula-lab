<?php

namespace App\Support\Assistant\Evals;

/**
 * What happened for one eval question: the question as sent (placeholders filled), the tools the model called with what they answered, and the
 * reply. `status` is the assistant's own: `answered`, `fallback` (the number guard never let a reply through) or `failed` (the provider failed).
 */
final readonly class EvalTranscript
{
    /**
     * @param  array<string, string>  $fixtures  Placeholder => value used for this transcript.
     * @param  list<array{name: string, input: array<string, mixed>, result: mixed, isError: bool}>  $toolCalls
     * @param  list<array{role: string, text: string}>  $history
     */
    public function __construct(
        public string $caseId,
        public string $question,
        public array $history,
        public array $fixtures,
        public array $toolCalls,
        public string $reply,
        public string $status,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['caseId'] ?? ''),
            (string) ($data['question'] ?? ''),
            array_values((array) ($data['history'] ?? [])),
            (array) ($data['fixtures'] ?? []),
            array_values((array) ($data['toolCalls'] ?? [])),
            (string) ($data['reply'] ?? ''),
            (string) ($data['status'] ?? ''),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'caseId' => $this->caseId,
            'question' => $this->question,
            'history' => $this->history,
            'fixtures' => $this->fixtures,
            'toolCalls' => $this->toolCalls,
            'reply' => $this->reply,
            'status' => $this->status,
        ];
    }
}
