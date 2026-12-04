<?php

namespace App\Support\Assistant\Evals;

/** Reads what the tools answered out of the messages of a provider request (the tool_result blocks the assistant sent back to the model). */
final class EvalPayloadReader
{
    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{id: string, name: string, result: mixed, isError: bool}> In the order the tools were called.
     */
    public static function toolResults(array $payload): array
    {
        $names = [];
        $results = [];
        foreach ((array) ($payload['messages'] ?? []) as $message) {
            if (! is_array($message['content'] ?? null)) {
                continue;
            }
            foreach ($message['content'] as $block) {
                if (($block['type'] ?? null) === 'tool_use') {
                    $names[(string) $block['id']] = (string) $block['name'];
                }
                if (($block['type'] ?? null) === 'tool_result') {
                    $content = $block['content'] ?? '';
                    $decoded = is_string($content) ? json_decode($content, true) : $content;
                    $results[] = [
                        'id' => (string) $block['tool_use_id'],
                        'name' => $names[(string) $block['tool_use_id']] ?? '',
                        'result' => is_array($decoded) ? $decoded : $content,
                        'isError' => (bool) ($block['is_error'] ?? false),
                    ];
                }
            }
        }

        return $results;
    }

    /** The value at a dot path (`data.value`, `data.lines.0.name`) of a tool answer, or null. */
    public static function at(mixed $result, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (! is_array($result) || ! array_key_exists($key, $result)) {
                return null;
            }
            $result = $result[$key];
        }

        return $result;
    }
}
