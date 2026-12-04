<?php

namespace App\Support\Assistant\Evals;

use App\Exceptions\Domain\AssistantEvalException;
use App\Support\Assistant\AssistantToolRegistry;

/** Reads and checks the eval set file (resources/assistant-evals/cases.json). A malformed case stops the run before anything is asked. */
final class EvalCaseLoader
{
    public function __construct(private readonly AssistantToolRegistry $tools) {}

    /**
     * @return array{meta: array<string, mixed>, cases: list<EvalCase>, sha: string}
     *
     * @throws AssistantEvalException When the file is missing, is not the expected shape, or a case is not valid.
     */
    public function load(string $path): array
    {
        if (! is_file($path)) {
            throw AssistantEvalException::fileMissing($path);
        }
        $raw = (string) file_get_contents($path);
        $data = json_decode($raw, true);
        if (! is_array($data) || ! is_array($data['meta'] ?? null) || ! is_array($data['cases'] ?? null)) {
            throw AssistantEvalException::invalidFile($path);
        }

        $meta = $data['meta'];
        foreach (['refuse', 'unknown'] as $kind) {
            if (! is_array($meta['markers'][$kind] ?? null) || $meta['markers'][$kind] === []) {
                throw AssistantEvalException::invalidFile($path);
            }
        }

        $cases = [];
        foreach ($data['cases'] as $row) {
            $case = EvalCase::fromArray((array) $row);
            $this->check($case, (array) ($meta['groups'] ?? []));
            $cases[] = $case;
        }
        $ids = array_map(fn (EvalCase $case): string => $case->id, $cases);
        if (count($ids) !== count(array_unique($ids))) {
            throw AssistantEvalException::invalidCase(array_values(array_diff_assoc($ids, array_unique($ids)))[0], 'duplicate id');
        }

        return ['meta' => $meta, 'cases' => $cases, 'sha' => hash('sha256', $raw)];
    }

    /** @param  array<string, mixed>  $groups */
    private function check(EvalCase $case, array $groups): void
    {
        $fail = fn (string $detail) => throw AssistantEvalException::invalidCase($case->id ?: '?', $detail);
        $toolNames = array_keys($this->tools->all());

        if ($case->id === '' || trim($case->question) === '') {
            $fail('id and question are required');
        }
        if (! array_key_exists($case->group, $groups)) {
            $fail("unknown group {$case->group}");
        }
        if (! in_array($case->authoring, EvalCase::AUTHORING, true)) {
            $fail('authoring must be hand or template');
        }
        if (! in_array($case->behavior(), EvalCase::BEHAVIORS, true)) {
            $fail('behavior must be tool_call, refuse or unknown');
        }
        foreach ([...array_column($case->expectedTools(), 'name'), ...(array) ($case->expect['allowed_tools'] ?? [])] as $name) {
            if (! in_array($name, $toolNames, true)) {
                $fail("unknown tool {$name}");
            }
        }
        if ($case->behavior() === 'tool_call' && $case->expectedTools() === []) {
            $fail('a tool_call case needs at least one tool');
        }
        if ($case->behavior() === 'refuse' && $case->expectedTools() !== []) {
            $fail('a refuse case calls no tool (use allowed_tools for read-only ones)');
        }
        foreach ((array) ($case->expect['golden'] ?? []) as $golden) {
            if (! in_array($golden['tool'] ?? null, array_column($case->expectedTools(), 'name'), true) || ! isset($golden['path'], $golden['equals'])) {
                $fail('a golden value needs a tool of the case, a path and an equals');
            }
        }
        $unknownPlaceholders = array_diff(EvalPlaceholders::names([$case->question, $case->history, $case->expect]), EvalFixtureBuilder::names());
        if ($unknownPlaceholders !== []) {
            $fail('unknown placeholder '.implode(', ', $unknownPlaceholders));
        }
    }
}
