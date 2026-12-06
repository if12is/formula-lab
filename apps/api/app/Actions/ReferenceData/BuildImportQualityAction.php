<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\CodexOilValue;
use App\Models\CosingEntry;
use App\Models\DidEntry;
use App\Models\FrameFormulationLimit;
use App\Models\IfraCategory;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Models\ObfProduct;
use App\Models\ReferenceImport;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * E-11: the data-quality report of one import, stored on the import itself (reference_imports.quality) and shown on the reference-data screen:
 *   counts     : read / new / changed / removed / unchanged, and the change in rows read against the previous import of the same dataset;
 *   nulls      : for each important field, how many current rows leave it empty (a gap is counted, never filled);
 *   conflicts  : places where this dataset disagrees with data already stored (another annex, an earlier value) and a person should look.
 * A conflict is a prompt to review, not a verdict: the report says what disagrees and never decides which side is right.
 */
final class BuildImportQualityAction
{
    public function __construct(private Clock $clock) {}

    /** @return array<string, mixed> */
    public function __invoke(ReferenceImport $import): array
    {
        $previous = ReferenceImport::query()->where('dataset', $import->dataset)->whereKeyNot($import->getKey())->newestFirst()->first();
        [$nulls, $total] = $this->nulls($import->dataset);
        $conflicts = $this->conflicts($import);
        $limit = (int) config('reference_data.quality.conflict_list_limit', 100);

        return [
            'generated_on' => $this->clock->now()->toDateString(),
            'counts' => [
                'read' => $import->rows_read,
                'new' => $import->rows_new,
                'changed' => $import->rows_changed,
                'removed' => $import->rows_removed,
                'unchanged' => $import->rows_unchanged,
            ],
            'previous' => $previous === null ? null : [
                'retrieved_at' => $previous->retrieved_at->toDateString(),
                'rows_read' => $previous->rows_read,
                'delta_rows_read' => $import->rows_read - $previous->rows_read,
            ],
            'current_rows' => $total,
            'nulls' => $nulls,
            'conflicts' => ['count' => count($conflicts), 'listed' => array_slice($conflicts, 0, $limit)],
            'needs_attention' => $conflicts !== [] || array_sum(array_column($nulls, 'null')) > 0 || $import->rows_removed > 0,
        ];
    }

    /** @return array{0: list<array{field: string, null: int, total: int}>, 1: int} */
    private function nulls(ReferenceDataset $dataset): array
    {
        return match (true) {
            in_array($dataset, [ReferenceDataset::CosingAnnexII, ReferenceDataset::CosingAnnexIII, ReferenceDataset::CosingAnnexIV, ReferenceDataset::CosingAnnexV, ReferenceDataset::CosingAnnexVI], true) => $this->countNulls(
                CosingEntry::query()->where('annex', CosingAnnex::from(strtoupper(substr($dataset->value, 13))))->whereNull('removed_at'),
                ['inci_name', 'cas_numbers', 'ec_raw', 'product_type', 'max_percent', 'conditions', 'updated_on'],
            ),
            $dataset === ReferenceDataset::IfraStandards => $this->ifraNulls(),
            $dataset === ReferenceDataset::IfraCategories => $this->countNulls(IfraCategory::query()->whereNull('removed_at'), ['description']),
            $dataset === ReferenceDataset::CodexOils => $this->countNulls(CodexOilValue::query()->whereNull('removed_at'), ['min_value', 'max_value', 'unit', 'condition_note']),
            $dataset === ReferenceDataset::FrameFormulations => $this->frameNulls(),
            $dataset === ReferenceDataset::ObfProducts => $this->obfNulls(),
            default => $this->didNulls(),
        };
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $fields
     * @return array{0: list<array{field: string, null: int, total: int}>, 1: int}
     */
    private function countNulls(Builder $query, array $fields): array
    {
        $total = (clone $query)->count();
        $nulls = [];

        foreach ($fields as $field) {
            $empty = $field === 'cas_numbers' ? (clone $query)->whereRaw("cas_numbers = '[]'::jsonb") : (clone $query)->whereNull($field);
            $nulls[] = ['field' => $field, 'null' => $empty->count(), 'total' => $total];
        }

        return [$nulls, $total];
    }

    /**
     * A "to 100" row (the balance of the formula) has no maximum by design, so it is not counted as an empty maximum; a cell that is neither a number
     * nor "to 100" is.
     *
     * @return array{0: list<array{field: string, null: int, total: int}>, 1: int}
     */
    private function frameNulls(): array
    {
        $current = FrameFormulationLimit::query()->whereNull('removed_at');
        $total = (clone $current)->count();
        $withMaximum = (clone $current)->where('limit_kind', '!=', 'balance');

        return [[
            ['field' => 'max_percent', 'null' => (clone $withMaximum)->whereNull('max_percent')->count(), 'total' => (clone $withMaximum)->count()],
            ['field' => 'basis', 'null' => (clone $current)->whereNull('basis')->count(), 'total' => $total],
            ['field' => 'examples', 'null' => (clone $current)->whereNull('examples')->count(), 'total' => $total],
        ], $total];
    }

    /**
     * E-09: the market-analysis dataset has no conflicts to find (it is never compared with the regulatory data); its gaps are the products that do not
     * say their name, brand, category or ingredients.
     *
     * @return array{0: list<array{field: string, null: int, total: int}>, 1: int}
     */
    private function obfNulls(): array
    {
        [$nulls, $total] = $this->countNulls(ObfProduct::query()->whereNull('removed_at'), ['name', 'brand', 'category', 'ingredients_text']);
        $nulls[] = ['field' => 'ingredients', 'null' => ObfProduct::query()->whereNull('removed_at')->where('ingredient_count', 0)->count(), 'total' => $total];

        return [$nulls, $total];
    }

    /** @return array{0: list<array{field: string, null: int, total: int}>, 1: int} */
    private function ifraNulls(): array
    {
        [$nulls, $total] = $this->countNulls(IfraStandard::query()->whereNull('removed_at'), ['cas_text', 'amendment', 'type_raw']);
        $limits = IfraStandardLimit::query()->where('kind', 'limit');
        $nulls[] = ['field' => 'limit_percent', 'null' => (clone $limits)->whereNull('limit_percent')->count(), 'total' => (clone $limits)->count()];

        return [$nulls, $total];
    }

    /** @return array{0: list<array{field: string, null: int, total: int}>, 1: int} */
    private function didNulls(): array
    {
        $rows = DidEntry::query()->whereNull('removed_at')->get(['cas_raw', 'ec_raw', 'parameters']);
        $parameterCells = 0;
        $parameterNulls = 0;

        foreach ($rows as $row) {
            foreach ($row->parameters as $parameter) {
                $parameterCells++;
                $parameterNulls += ($parameter['value'] ?? null) === null ? 1 : 0;
            }
        }

        return [[
            ['field' => 'cas_raw', 'null' => $rows->whereNull('cas_raw')->count(), 'total' => $rows->count()],
            ['field' => 'ec_raw', 'null' => $rows->whereNull('ec_raw')->count(), 'total' => $rows->count()],
            ['field' => 'parameter_value', 'null' => $parameterNulls, 'total' => $parameterCells],
        ], $rows->count()];
    }

    /** @return list<array{kind: string, label: string, detail: string}> */
    private function conflicts(ReferenceImport $import): array
    {
        $dataset = $import->dataset;
        $conflicts = [];

        if ($dataset === ReferenceDataset::CosingAnnexII) {
            $other = $this->casMap(CosingEntry::query()->where('annex', '!=', CosingAnnex::II)->whereNull('removed_at'), fn (CosingEntry $row): string => "Annex {$row->annex->value} #{$row->ref_number}");

            foreach (CosingEntry::query()->where('annex', CosingAnnex::II)->whereNull('removed_at')->get() as $entry) {
                foreach ($entry->cas_numbers as $cas) {
                    if (isset($other[$cas])) {
                        $conflicts[] = ['kind' => 'prohibited_and_listed', 'label' => "{$cas} (Annex II #{$entry->ref_number})", 'detail' => $other[$cas]];
                    }
                }
            }
        } elseif (str_starts_with($dataset->value, 'cosing_annex_')) {
            $prohibited = $this->prohibitedMap();
            $annex = CosingAnnex::from(strtoupper(substr($dataset->value, 13)));

            foreach (CosingEntry::query()->where('annex', $annex)->whereNull('removed_at')->get() as $entry) {
                foreach ($entry->cas_numbers as $cas) {
                    if (isset($prohibited[$cas])) {
                        $conflicts[] = ['kind' => 'prohibited_and_listed', 'label' => "{$cas} (Annex {$annex->value} #{$entry->ref_number})", 'detail' => $prohibited[$cas]];
                    }
                }
            }
        } elseif ($dataset === ReferenceDataset::IfraStandards) {
            $prohibited = $this->prohibitedMap();

            foreach (IfraStandard::query()->whereNull('removed_at')->get() as $standard) {
                foreach ($standard->cas_numbers as $cas) {
                    if (isset($prohibited[$cas])) {
                        $conflicts[] = ['kind' => 'ifra_limit_on_prohibited', 'label' => "{$cas} ({$standard->standard_key})", 'detail' => $prohibited[$cas]];
                    }
                }
            }
        } elseif ($dataset === ReferenceDataset::DidList) {
            $prohibited = $this->prohibitedMap();

            foreach (DidEntry::query()->whereNull('removed_at')->get() as $entry) {
                foreach ($entry->cas_numbers as $cas) {
                    if (isset($prohibited[$cas])) {
                        $conflicts[] = ['kind' => 'did_on_prohibited', 'label' => "{$cas} ({$entry->did_number})", 'detail' => $prohibited[$cas]];
                    }
                }
            }
        }

        if (in_array($dataset, [ReferenceDataset::CodexOils, ReferenceDataset::DidList, ReferenceDataset::FrameFormulations], true)) {
            $conflicts = [...$conflicts, ...$this->valueChanges($import)];
        }

        return $conflicts;
    }

    /** Values that differ from what was stored before this import (for a hand-extracted table a changed number is worth a second look). @return list<array{kind: string, label: string, detail: string}> */
    private function valueChanges(ReferenceImport $import): array
    {
        $changes = [];

        foreach (($import->report['changed']['listed'] ?? []) as $item) {
            $moved = array_intersect_key($item['changes'] ?? [], array_flip(['min_value', 'max_value', 'max_percent', 'parameters']));

            foreach ($moved as $field => $change) {
                $changes[] = ['kind' => 'value_changed', 'label' => $item['label'], 'detail' => "{$field}: ".($change['old'] ?? 'null').' -> '.($change['new'] ?? 'null')];
            }
        }

        return $changes;
    }

    /** @return array<string, string> CAS number => where Annex II (prohibited) names it. */
    private function prohibitedMap(): array
    {
        return $this->casMap(CosingEntry::query()->where('annex', CosingAnnex::II)->whereNull('removed_at'), fn (CosingEntry $row): string => "CosIng Annex II #{$row->ref_number}");
    }

    /**
     * @param  Builder<CosingEntry>  $query
     * @param  callable(CosingEntry): string  $where
     * @return array<string, string>
     */
    private function casMap(Builder $query, callable $where): array
    {
        $map = [];

        foreach ($query->get(['annex', 'ref_number', 'cas_numbers']) as $row) {
            foreach ($row->cas_numbers as $cas) {
                $map[$cas] ??= $where($row);
            }
        }

        return $map;
    }
}
