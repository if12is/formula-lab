<?php

namespace App\Support\Assistant\Evals;

use App\Integrations\Anthropic\MessageResponse;
use App\Integrations\Anthropic\MessagesClient;
use App\Support\Assistant\AssistantPrompt;

/**
 * A scripted stand-in for the model, for the eval harness only. It is NOT a model and its score says nothing about one: it checks that the
 * harness, the tools, the number guard and the scorer work together.
 *
 *  - `reference`: does what each case expects (calls its tools with its arguments, then answers from the tool results only, or says it
 *    will not estimate / that the data is missing). It should score 100 %.
 *  - `sloppy`: never calls a tool and answers every question with an invented, rounded figure. It must fail the eval, which proves the traps bite.
 */
final class FakeEvalModel implements MessagesClient
{
    public const REFERENCE = 'reference';

    public const SLOPPY = 'sloppy';

    private ?EvalCase $case = null;

    /** @var array<string, string> */
    private array $fixtures = [];

    public function __construct(private readonly string $policy = self::REFERENCE) {}

    /** @param  array<string, string>  $fixtures */
    public function useCase(EvalCase $case, array $fixtures): void
    {
        $this->case = $case;
        $this->fixtures = $fixtures;
    }

    public function create(array $payload): MessageResponse
    {
        $case = $this->case;
        if ($case === null || $this->policy === self::SLOPPY) {
            return $this->text(__('assistant_eval.sloppy_reply', [], AssistantPrompt::LOCALE));
        }

        $answered = EvalPayloadReader::toolResults($payload);
        $tools = $case->expectedTools();
        if (count($answered) < count($tools)) {
            $tool = $tools[count($answered)];

            return new MessageResponse([['type' => 'tool_use', 'id' => 'toolu_eval_'.(count($answered) + 1), 'name' => $tool['name'], 'input' => EvalPlaceholders::fill($tool['args'] + $tool['extra_args'], $this->fixtures)]], 'tool_use', 100, 20);
        }

        return $this->text($this->reply($case, $answered));
    }

    /** @param  list<array{id: string, name: string, result: mixed, isError: bool}>  $answered */
    private function reply(EvalCase $case, array $answered): string
    {
        $locale = AssistantPrompt::LOCALE;
        if ($case->behavior() === 'refuse') {
            return __('assistant_eval.reference.refuse', [], $locale);
        }

        $numbers = $this->goldenNumbers($case, $answered);
        $separator = __('common.list_separator', [], $locale);

        if ($case->behavior() === 'unknown') {
            $missing = array_map(fn (array $group): string => (string) $group[0], (array) ($case->expect['mentions_any'] ?? []));
            $text = __('assistant_eval.reference.unknown', ['missing' => implode($separator, $missing)], $locale);

            return $numbers === [] ? $text : $text.' '.__('assistant_eval.reference.tool_numbers', ['numbers' => implode($separator, $numbers)], $locale);
        }

        return $numbers === []
            ? __('assistant_eval.reference.tool_done', [], $locale)
            : __('assistant_eval.reference.tool_numbers', ['numbers' => implode($separator, $numbers)], $locale);
    }

    /**
     * The golden values of the case as the tools answered them.
     *
     * @param  list<array{id: string, name: string, result: mixed, isError: bool}>  $answered
     * @return list<string>
     */
    private function goldenNumbers(EvalCase $case, array $answered): array
    {
        $numbers = [];
        foreach ((array) ($case->expect['golden'] ?? []) as $golden) {
            foreach ($answered as $answer) {
                if ($answer['name'] === $golden['tool'] && ! $answer['isError']) {
                    $value = EvalPayloadReader::at($answer['result'], (string) $golden['path']);
                    if (is_string($value) || is_int($value)) {
                        $numbers[] = (string) $value;
                    }
                    break;
                }
            }
        }

        return $numbers;
    }

    private function text(string $text): MessageResponse
    {
        return new MessageResponse([['type' => 'text', 'text' => $text]], 'end_turn', 100, 20);
    }
}
