<?php

namespace App\Support\StartingPoints;

use App\Models\StartingFormula;
use App\Models\StartingPoint;
use App\Support\DecimalNormalizer;

/**
 * The one shape of a suggestion on every screen and in the assistant: a range or a formula with its source, where in the source,
 * the source's own words, the retrieval date and its confidence. A bound the source does not state stays null (shown as "not stated").
 */
final class StartingPointPresenter
{
    /** @return array<string, mixed> */
    public function range(StartingPoint $range): array
    {
        $range->loadMissing(['source', 'family']);

        return [
            'id' => $range->getKey(),
            'family_id' => $range->product_family_id,
            'family' => $range->family->displayName(),
            'family_code' => $range->family->code,
            'role' => $range->role,
            'material_class' => $range->material_class,
            'context' => $range->context,
            'basis' => $range->basis->value,
            'min' => $this->decimal($range->min_pct),
            'typical' => $this->decimal($range->typical_pct),
            'max' => $this->decimal($range->max_pct),
            'confidence' => $range->confidence->value,
            'derived' => $range->derived,
            'source' => $this->source($range->source->title, $range->source->url, $range->retrieved_on->toDateString(), $range->source_id),
            'locator' => $range->locator,
            'quote' => $range->quote,
            'note' => $range->note,
        ];
    }

    /** @return array<string, mixed> */
    public function formula(StartingFormula $formula): array
    {
        $formula->loadMissing(['source', 'family']);

        return [
            'id' => $formula->getKey(),
            'code' => $formula->code,
            'use_url' => route('starting-points.use', $formula, false),
            'name' => $formula->displayName(),
            'family_id' => $formula->product_family_id,
            'family' => $formula->family->displayName(),
            'family_code' => $formula->family->code,
            'basis' => $formula->basis->value,
            'status' => $formula->status->value,
            'importable' => $formula->importable,
            'not_importable_reason' => $formula->not_importable_reason,
            'lines' => array_map(fn (array $line): array => [
                'role' => $line['role'],
                'material_class' => $line['materialClass'],
                'percent' => $line['percent'],
                'qs' => $line['qs'],
            ], $formula->lines),
            'extra_lines' => array_map(fn (array $line): array => [
                'name' => $line['name'],
                'percent' => $line['percent'],
                'basis' => $line['basis'] === 'v/v' ? 'vv' : 'ww',
                'note' => $line['note'],
            ], $formula->extra_lines),
            'total' => $this->decimal($formula->total_pct),
            'confidence' => $formula->confidence->value,
            'source' => $this->source($formula->source->title, $formula->source->url, $formula->retrieved_on->toDateString(), $formula->source_id),
            'locator' => $formula->locator,
            'quote' => $formula->quote,
            'note' => $formula->note,
        ];
    }

    /** @return array{id: string, title: string, url: string|null, retrieved_on: string} */
    private function source(string $title, ?string $url, string $retrievedOn, string $id): array
    {
        return ['id' => $id, 'title' => $title, 'url' => $url, 'retrieved_on' => $retrievedOn];
    }

    private function decimal(?string $value): ?string
    {
        return $value === null ? null : DecimalNormalizer::normalize($value);
    }
}
