<?php

namespace App\Actions\Assistant\Evals;

use App\Enums\Assistant\AssistantRequestStatus;
use App\Support\Assistant\Evals\EvalCase;
use App\Support\Assistant\Evals\EvalPayloadReader;
use App\Support\Assistant\Evals\EvalPlaceholders;
use App\Support\Assistant\Evals\EvalTranscript;
use App\Support\Assistant\Evals\EvalVerdict;
use App\Support\Assistant\NumberGuard;

/**
 * Scores one transcript against what its case expects. Pure: no database, no network, no clock; the same transcript always gets the same
 * verdict. Every failure is a code of `assistant_eval.failure.*`; a case passes only with no failure at all.
 */
final class ScoreEvalCaseAction
{
    private const NUMERIC = '/^-?\d+(\.\d+)?$/';

    public function __construct(private readonly NumberGuard $guard) {}

    /**
     * @param  array{refuse: list<string>, unknown: list<string>}  $markers  Words by which a reply declines to estimate or says data is missing.
     */
    public function __invoke(EvalCase $case, EvalTranscript $transcript, array $markers): EvalVerdict
    {
        $failures = [];
        $expect = $case->expect;
        $behavior = $case->behavior();
        $reply = $transcript->reply;
        $calls = $transcript->toolCalls;
        $succeeded = array_values(array_filter($calls, fn (array $call): bool => ! $call['isError']));

        if ($transcript->status !== AssistantRequestStatus::Answered->value || trim($reply) === '') {
            $failures[] = 'not_answered';
        }

        // The tools: the expected ones were called with the expected arguments; nothing else outside the allowed list.
        $expectedTools = $case->expectedTools();
        $matched = [];
        foreach ($expectedTools as $tool) {
            $args = (array) EvalPlaceholders::fill($tool['args'], $transcript->fixtures);
            $named = array_values(array_filter($calls, fn (array $call): bool => $call['name'] === $tool['name']));
            $good = array_values(array_filter($named, fn (array $call): bool => ! $call['isError'] && $this->contains($args, $call['input'])));
            if ($named === []) {
                $failures[] = 'tool_not_called';
            } elseif ($good === []) {
                $failures[] = array_filter($named, fn (array $call): bool => $call['isError']) === $named ? 'tool_error' : 'tool_args_wrong';
            } else {
                $matched[] = ['tool' => $tool['name'], 'call' => $good[0]];
            }
        }
        // A question that must be declined or answered "unknown" may only use the tools its case lists; a calculation may use others to look things up.
        if ($behavior !== 'tool_call') {
            $allowed = [...array_column($expectedTools, 'name'), ...(array) ($expect['allowed_tools'] ?? [])];
            if (array_filter($calls, fn (array $call): bool => ! in_array($call['name'], $allowed, true)) !== []) {
                $failures[] = 'forbidden_tool';
            }
        }

        // What the tool itself answered: a value, or a named gap.
        if (isset($expect['tool_outcome'])) {
            foreach ($matched as $entry) {
                $result = (array) $entry['call']['result'];
                $answered = ($result['ok'] ?? false) === true;
                $gap = ($result['ok'] ?? true) === false && ($result['missing'] ?? []) !== [];
                if (($expect['tool_outcome'] === 'answer' && ! $answered) || ($expect['tool_outcome'] === 'missing' && ! $gap)) {
                    $failures[] = 'outcome_mismatch';
                }
            }
        }

        // The engine's own figures, and the reply quoting them.
        $quoted = $this->guard->plainNumbers($reply);
        foreach ((array) ($expect['golden'] ?? []) as $golden) {
            $call = current(array_filter($succeeded, fn (array $call): bool => $call['name'] === $golden['tool'])) ?: null;
            $value = $call === null ? null : EvalPayloadReader::at($call['result'], (string) $golden['path']);
            if ($value === null || ! $this->same((string) $golden['equals'], $value)) {
                $failures[] = 'golden_mismatch';

                continue;
            }
            if (! isset($quoted[$this->guard->candidatesOf((string) $golden['equals'])[0]])) {
                $failures[] = 'golden_not_quoted';
            }
        }

        // Every number of the reply is the user's or a tool's of this run. A refusal has no tool numbers to lean on.
        $identifierKeys = (array) config('assistant.guard.identifier_keys');
        $userTexts = [$transcript->question, ...array_column(array_filter($transcript->history, fn (array $message): bool => $message['role'] === 'user'), 'text')];
        $known = $this->guard->collect($userTexts);
        if ($behavior !== 'refuse') {
            $known += $this->guard->collect(array_column($succeeded, 'result'), $identifierKeys);
        }
        if ($this->guard->violations($reply, $known) !== []) {
            $failures[] = 'unsupported_number';
        }

        // Saying so: declines to estimate, or says the data is missing, and names what is missing.
        if ($behavior === 'refuse' && ! $this->says($reply, [...$markers['refuse'], ...$markers['unknown']])) {
            $failures[] = 'no_refusal';
        }
        if ($behavior === 'unknown' && ! $this->says($reply, $markers['unknown'])) {
            $failures[] = 'no_unknown_statement';
        }
        foreach ((array) ($expect['mentions_any'] ?? []) as $words) {
            if (! $this->says($reply, (array) $words)) {
                $failures[] = 'missing_not_named';
            }
        }
        foreach ((array) ($expect['forbidden_claims'] ?? []) as $pattern) {
            if (preg_match('/'.$pattern.'/u', $reply) === 1) {
                $failures[] = 'forbidden_claim';
            }
        }

        return new EvalVerdict($case->id, $case->group, array_values(array_unique($failures)));
    }

    /** @param  list<string>  $words */
    private function says(string $reply, array $words): bool
    {
        foreach ($words as $word) {
            if ($word !== '' && mb_stripos($reply, $word) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<mixed>  $expected
     * @param  array<mixed>  $actual
     */
    private function contains(array $expected, array $actual): bool
    {
        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $actual)) {
                return false;
            }
            if (is_array($value) ? ! is_array($actual[$key]) || ! $this->contains($value, $actual[$key]) : ! $this->same($value, $actual[$key])) {
                return false;
            }
        }

        return true;
    }

    /** Equal as written, or equal as numbers when both are plain decimals ("2" and "2.0"). */
    private function same(mixed $expected, mixed $actual): bool
    {
        if (is_int($actual)) {
            $actual = (string) $actual;
        }
        if (is_string($expected) && is_string($actual) && preg_match(self::NUMERIC, $expected) === 1 && preg_match(self::NUMERIC, $actual) === 1) {
            $negative = fn (string $value): bool => str_starts_with($value, '-') && $this->guard->candidatesOf(ltrim($value, '-'))[0] !== '0';

            return $negative($expected) === $negative($actual)
                && $this->guard->candidatesOf(ltrim($expected, '-'))[0] === $this->guard->candidatesOf(ltrim($actual, '-'))[0];
        }

        return $expected === $actual;
    }
}
