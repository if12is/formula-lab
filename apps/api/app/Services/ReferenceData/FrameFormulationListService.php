<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\FrameLimitKind;
use App\Http\Filters\ListQuery;
use App\Models\FrameFormulationLimit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** E-03: the UK frame formulation limits (product category x ingredient class x maximum), each with its source page, the basis as the page states it and its confidence. */
final class FrameFormulationListService
{
    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        $categories = FrameFormulationLimit::query()->select('category_code', 'category_name')->distinct()->get()
            ->sortBy(fn (FrameFormulationLimit $row): int => (int) $row->category_code)
            ->map(fn (FrameFormulationLimit $row): array => ['value' => $row->category_code, 'label' => $row->category_code.' '.$row->category_name])->values()->all();
        $formulations = FrameFormulationLimit::query()->select('formulation_code', 'formulation_name')->distinct()->get()
            ->sortBy('formulation_code', SORT_NATURAL)
            ->map(fn (FrameFormulationLimit $row): array => ['value' => $row->formulation_code, 'label' => $row->formulation_code.' '.$row->formulation_name])->values()->all();

        return ListQuery::for(FrameFormulationLimit::query(), $request)
            ->search(['ingredient', 'examples', 'formulation_name', 'formulation_code'], 'reference_data.frame.search_placeholder')
            ->select('category', $categories, column: 'category_code', labelKey: 'reference_data.frame.filters.category')
            ->select('formulation', $formulations, column: 'formulation_code', labelKey: 'reference_data.frame.filters.formulation')
            ->select('kind', FrameLimitKind::class, column: 'limit_kind', labelKey: 'reference_data.frame.filters.kind')
            ->numberRange('max', 'max_percent', 'reference_data.frame.filters.max')
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.frame.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['formulation' => 'formulation_code', 'ingredient' => 'ingredient', 'max' => 'max_percent', 'retrieved' => 'retrieved_at'], default: 'formulation', labelPrefix: 'reference_data.frame.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (FrameFormulationLimit $row): array => [
                'id' => $row->getKey(),
                'category_code' => $row->category_code,
                'category_name' => $row->category_name,
                'formulation_code' => $row->formulation_code,
                'formulation_name' => $row->formulation_name,
                'position' => $row->position,
                'ingredient' => $row->ingredient,
                'examples' => $row->examples,
                'kind' => $row->limit_kind->value,
                'max' => $row->max_percent,
                'max_raw' => $row->max_raw,
                'max_header' => $row->max_header,
                'basis' => $row->basis,
                'source_url' => $row->source_url,
                'version' => $row->document_version,
                'retrieved_on' => $row->retrieved_at->toDateString(),
                'confidence' => $row->confidence,
                'removed' => $row->removed_at !== null,
            ]);
    }
}
