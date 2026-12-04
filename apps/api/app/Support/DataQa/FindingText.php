<?php

namespace App\Support\DataQa;

use App\Enums\DataQa\DataQaFixKind;

/** The words of a finding: what was compared, in the interface language, built only from the figures the engine reported (no number is made here). */
final class FindingText
{
    /**
     * @param  array<string, mixed>  $facts
     */
    public function explanation(string $check, ?string $property, array $facts): string
    {
        $params = [
            ...array_map(fn (mixed $value): string => $value === null ? '—' : (string) $value, $facts),
            'property' => $this->propertyLabel($property),
            'what' => $this->valueText($facts),
        ];
        if (isset($facts['side'])) {
            $params['side'] = __("data_qa.sides.{$facts['side']}");
        }

        return (string) __("data_qa.explain.{$check}", $params);
    }

    /** @param  array<string, mixed>|null  $fix */
    public function fix(?array $fix): string
    {
        return $fix === null ? __('data_qa.fix.none') : __('data_qa.fix.'.DataQaFixKind::from($fix['kind'])->value);
    }

    public function propertyLabel(?string $property): ?string
    {
        if ($property === null) {
            return null;
        }
        $key = config("properties.{$property}.label_key");

        return $key === null ? $property : (string) __($key);
    }

    /**
     * A value, or a range, with its unit, as the finding compared it.
     *
     * @param  array<string, mixed>  $facts
     */
    private function valueText(array $facts): string
    {
        $unit = (string) ($facts['unit'] ?? '');
        if (($facts['value'] ?? null) !== null) {
            return trim("{$facts['value']} {$unit}");
        }

        return trim(($facts['min'] ?? '—').' – '.($facts['max'] ?? '—').' '.$unit);
    }
}
