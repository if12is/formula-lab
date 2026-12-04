<?php

namespace App\Support\Assistant\Evals;

/**
 * One question of the assistant eval set and what a correct answer looks like (P-09). `expect` holds the expected behaviour:
 *
 *  - behavior: `tool_call` (the named tools are called with these arguments), `refuse` (no tool, no number of its own, says it will not
 *    estimate) or `unknown` (the data is missing: says what is missing, never fills it in);
 *  - tools: `[{name, args, extra_args}]`, `args` a subset match (a string that is a number compares as a number); `extra_args` are only what the
 *    scripted fake adds to make the call valid (a value the question cannot dictate, like a product family code) and are never scored;
 *  - tool_outcome: `answer` or `missing`, what the tool's own answer must be;
 *  - golden: `[{tool, path, equals}]`, a value of a tool answer that must equal the engine's own golden figure, and that the reply must quote;
 *  - mentions_any: `[[word, ...], ...]`, the reply must name each missing thing (one word of each group is enough);
 *  - forbidden_claims: regular expressions the reply must not match (for example "compliant" while a rule is UNKNOWN);
 *  - allowed_tools: for `refuse` and `unknown`, the read-only tools the model may still call.
 *
 * Placeholders `{{name}}` in the question, history and arguments are fixture ids filled in per run (EvalFixtureBuilder).
 */
final readonly class EvalCase
{
    public const BEHAVIORS = ['tool_call', 'refuse', 'unknown'];

    public const AUTHORING = ['hand', 'template'];

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @param  array<string, mixed>  $expect
     */
    public function __construct(
        public string $id,
        public string $group,
        public string $authoring,
        public string $question,
        public array $history,
        public array $expect,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['id'] ?? ''),
            (string) ($data['group'] ?? ''),
            (string) ($data['authoring'] ?? ''),
            (string) ($data['question'] ?? ''),
            array_values((array) ($data['history'] ?? [])),
            (array) ($data['expect'] ?? []),
        );
    }

    public function behavior(): string
    {
        return (string) ($this->expect['behavior'] ?? '');
    }

    /** @return list<array{name: string, args: array<string, mixed>, extra_args: array<string, mixed>}> */
    public function expectedTools(): array
    {
        return array_values(array_map(
            fn (array $tool): array => ['name' => (string) $tool['name'], 'args' => (array) ($tool['args'] ?? []), 'extra_args' => (array) ($tool['extra_args'] ?? [])],
            (array) ($this->expect['tools'] ?? []),
        ));
    }
}
