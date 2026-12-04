<?php

namespace App\Support\Assistant;

/** What the tools answered during one turn: the guard reads the numbers from here, and explain_result reads the answers. */
final class ToolContext
{
    /** @var list<array{id: string, name: string, result: array<string, mixed>}> */
    private array $results = [];

    /**
     * @param  string|null  $consentKey  The browser session whose privacy consent gates the tools (P-10); null = no session, so no consent.
     * @param  list<string>  $userTexts  What the person typed in this conversation (the question and the earlier user messages): a tool that must not guess checks its quotes against these. Empty for a programmatic call.
     */
    public function __construct(public readonly ?string $consentKey = null, public readonly array $userTexts = []) {}

    /** @param  array<string, mixed>  $result */
    public function record(string $toolUseId, string $name, array $result): void
    {
        $this->results[] = ['id' => $toolUseId, 'name' => $name, 'result' => $result];
    }

    /** @return array<string, mixed>|null The latest answer of the tool in this turn. */
    public function latest(string $name): ?array
    {
        foreach (array_reverse($this->results) as $entry) {
            if ($entry['name'] === $name) {
                return $entry['result'];
            }
        }

        return null;
    }

    /** @return list<array{id: string, name: string, result: array<string, mixed>}> Every answer of the turn with the tool call it belongs to, in order (the chips read from here). */
    public function entries(): array
    {
        return $this->results;
    }

    /** @return list<array<string, mixed>> Every answer of the turn, in order. */
    public function results(): array
    {
        return array_column($this->results, 'result');
    }

    public function count(): int
    {
        return count($this->results);
    }
}
