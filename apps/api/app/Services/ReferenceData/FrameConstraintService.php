<?php

namespace App\Services\ReferenceData;

use App\Models\FrameFormulationLimit;

/**
 * M-04 (reference only): the ingredient-class limits of the UK frame formulations a product type (cream, lotion, gel, butter) could be held against,
 * read straight from the stored rows of etl:frame-formulations. Each candidate formulation is listed on its own (never merged into one range). A
 * candidate that was not imported is reported as missing, and a limit that is not a number stays null. Nothing here is a safety verdict or enforced.
 */
final class FrameConstraintService
{
    /**
     * @return list<array{type: string, family: string, basis: string, formulations: list<array{code: string, stored: bool, name: ?string, source_url: ?string, retrieved_at: ?string, limits: list<array{ingredient: string, kind: string, max_percent: ?string, max_raw: ?string, basis: ?string}>}>, missing: list<string>, complete: bool}>
     */
    public function constraints(): array
    {
        $rows = FrameFormulationLimit::query()->whereNull('removed_at')->orderBy('formulation_code')->orderBy('position')->get()->groupBy('formulation_code');
        $families = (array) config('frame_formulation_families.families');
        $out = [];

        foreach ((array) config('frame_formulation_families.product_types') as $type => $family) {
            $config = $families[$family] ?? ['basis' => 'inferred', 'formulations' => []];
            $formulations = [];
            $missing = [];

            foreach ($config['formulations'] as $code) {
                $limits = $rows->get($code);

                if ($limits === null) {
                    $missing[] = $code;
                }

                $first = $limits?->first();
                $formulations[] = [
                    'code' => $code,
                    'stored' => $limits !== null,
                    'name' => $first?->formulation_name,
                    'source_url' => $first?->source_url,
                    'retrieved_at' => $first?->retrieved_at?->toDateString(),
                    'limits' => ($limits ?? collect())->map(fn (FrameFormulationLimit $limit): array => [
                        'ingredient' => $limit->ingredient,
                        'kind' => $limit->limit_kind->value,
                        'max_percent' => $limit->max_percent,
                        'max_raw' => $limit->max_raw,
                        'basis' => $limit->basis,
                    ])->values()->all(),
                ];
            }

            $out[] = ['type' => $type, 'family' => $family, 'basis' => $config['basis'], 'formulations' => $formulations, 'missing' => $missing, 'complete' => $missing === [] && $formulations !== []];
        }

        return $out;
    }
}
