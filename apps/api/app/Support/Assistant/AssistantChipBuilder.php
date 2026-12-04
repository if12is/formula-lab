<?php

namespace App\Support\Assistant;

use Illuminate\Support\Arr;

/**
 * The number chips of an answer (S-08): the figures the panel shows as engine figures, read from the tool results of the turn through the paths in
 * config/assistant_chips.php. A chip carries the value exactly as the tool returned it (a decimal string, never reformatted or recomputed), its unit,
 * the confidence level and source the tool reported, and a link to the screen that holds it. Nothing here comes from the model's text, and a figure the
 * tool left empty has no chip: a gap is never drawn as a zero.
 */
final class AssistantChipBuilder
{
    /**
     * @return list<array{tool: string, callId: string, label: string, subject: string|null, value: string|null, unit: string|null, confidence: string|null, source: string|null, href: string|null, draft: bool}>
     */
    public function build(ToolContext $context): array
    {
        $specs = (array) config('assistant_chips.tools');
        $chips = [];

        foreach ($context->entries() as $entry) {
            foreach ((array) ($specs[$entry['name']] ?? []) as $spec) {
                foreach ($this->rows($spec, $entry['result']) as $row) {
                    $chip = $this->chip($spec, $row, $entry['result'], $entry['name'], $entry['id']);
                    if ($chip !== null) {
                        $chips[] = $chip;
                    }
                }
            }
        }

        return array_slice($chips, 0, (int) config('assistant_chips.max_chips'));
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $result
     * @return list<array<string, mixed>>
     */
    private function rows(array $spec, array $result): array
    {
        if (! isset($spec['from'])) {
            return [$result];
        }
        $rows = Arr::get($result, $spec['from']);

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>|null
     */
    private function chip(array $spec, array $row, array $result, string $tool, string $callId): ?array
    {
        $link = ($spec['link'] ?? false) === true;
        $value = isset($spec['value']) ? $this->scalar(Arr::get($row, $spec['value'])) : null;
        if ($value === null && ! $link) {
            return null;
        }

        return [
            'tool' => $tool,
            'callId' => $callId,
            'label' => (string) $spec['label'],
            'subject' => isset($spec['subject']) ? $this->scalar(Arr::get($row, $spec['subject'])) : null,
            'value' => $value,
            'unit' => isset($spec['unit']) ? $this->unit((string) $spec['unit'], $row) : null,
            'confidence' => isset($spec['confidence']) ? $this->confidence((string) $spec['confidence'], $row) : null,
            'source' => isset($spec['source']) ? $this->scalar(Arr::get($row, $spec['source'])) : null,
            'href' => isset($spec['href']) ? $this->href($spec['href'], $row, $result) : null,
            // A figure of an unconfirmed reading (L7) or a draft is drawn as a draft, never as data.
            'draft' => $link || $this->confidence((string) ($spec['confidence'] ?? ''), $row) === 'L7_estimate',
        ];
    }

    /** A figure as text: a string or number the tool returned, exactly; anything else (null, an array) is no figure. */
    private function scalar(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : (is_int($value) || is_float($value) ? (string) $value : null);
    }

    /** @param  array<string, mixed>  $row */
    private function unit(string $template, array $row): ?string
    {
        if (! str_contains($template, '{')) {
            return $template;
        }

        $missing = false;
        $unit = preg_replace_callback('/\{([^}]+)\}/', function (array $match) use ($row, &$missing): string {
            $part = $this->scalar(Arr::get($row, $match[1]));
            $missing = $missing || $part === null;

            return (string) $part;
        }, $template);

        return $missing ? null : $unit;
    }

    /** @param  array<string, mixed>  $row */
    private function confidence(string $spec, array $row): ?string
    {
        if ($spec === '') {
            return null;
        }

        return str_starts_with($spec, '=') ? substr($spec, 1) : $this->scalar(Arr::get($row, $spec));
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $href
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $result
     */
    private function href(array $href, array $row, array $result): ?string
    {
        [$route, $param, $path] = $href;
        $id = str_starts_with($path, '$') ? Arr::get($result, substr($path, 1)) : Arr::get($row, $path);

        return is_string($id) && $id !== '' ? route($route, [$param => $id], false) : null;
    }
}
