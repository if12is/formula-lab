<?php

namespace App\Support\Assistant\Evals;

use App\Integrations\Anthropic\MessageResponse;
use App\Integrations\Anthropic\MessagesClient;

/**
 * Wraps any provider and writes down every tool the model calls (name, input) and, from the next request, what the tool answered. The
 * assistant action itself is untouched: the eval sees exactly the conversation a user would have.
 */
final class RecordingMessagesClient implements MessagesClient
{
    /** @var array<string, array{name: string, input: array<string, mixed>, result: mixed, isError: bool}> By tool_use id. */
    private array $calls = [];

    public function __construct(private readonly MessagesClient $inner) {}

    public function create(array $payload): MessageResponse
    {
        foreach (EvalPayloadReader::toolResults($payload) as $answer) {
            if (isset($this->calls[$answer['id']])) {
                $this->calls[$answer['id']]['result'] = $answer['result'];
                $this->calls[$answer['id']]['isError'] = $answer['isError'];
            }
        }

        $response = $this->inner->create($payload);

        foreach ($response->toolUses() as $use) {
            $this->calls[$use['id']] = ['name' => $use['name'], 'input' => $use['input'], 'result' => null, 'isError' => false];
        }

        return $response;
    }

    /** @return list<array{name: string, input: array<string, mixed>, result: mixed, isError: bool}> */
    public function calls(): array
    {
        return array_values($this->calls);
    }
}
