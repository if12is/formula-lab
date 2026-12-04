<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\CodexStandard;
use App\Enums\ReferenceData\ReviewStatus;
use App\Http\Filters\ListQuery;
use App\Models\CodexOilValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** E-02: the Codex CXS 210/211 ranges typed in from the standard, with their source page, confidence and review flag. */
final class CodexListService
{
    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        $properties = CodexOilValue::query()->distinct()->orderBy('property')->pluck('property')->map(fn (string $property): array => ['value' => $property, 'label' => $this->propertyLabel($property)])->all();

        return ListQuery::for(CodexOilValue::query(), $request)
            ->search(['oil_name', 'oil_key'], 'reference_data.codex.search_placeholder')
            ->select('standard', CodexStandard::class, labelKey: 'reference_data.codex.filters.standard')
            ->select('property', $properties, labelKey: 'reference_data.codex.filters.property')
            ->select('review', ReviewStatus::class, column: 'review_status', labelKey: 'reference_data.codex.filters.review')
            ->select('range', [
                ['value' => 'with', 'labelKey' => 'reference_data.codex.range.with'],
                ['value' => 'without', 'labelKey' => 'reference_data.codex.range.without'],
            ], labelKey: 'reference_data.codex.filters.range', using: fn (Builder $query, string $value): Builder => $value === 'with' ? $query->where(fn (Builder $inner) => $inner->whereNotNull('min_value')->orWhereNotNull('max_value')) : $query->whereNull('min_value')->whereNull('max_value'))
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.codex.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['oil' => 'oil_name', 'property' => 'property', 'standard' => 'standard', 'retrieved' => 'retrieved_at'], default: 'oil', labelPrefix: 'reference_data.codex.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (CodexOilValue $row): array => [
                'id' => $row->getKey(),
                'standard' => $row->standard->value,
                'oil_key' => $row->oil_key,
                'oil_name' => $row->oil_name,
                'property' => $row->property,
                'property_label' => $this->propertyLabel($row->property),
                'unit' => $row->unit,
                'condition_note' => $row->condition_note,
                'min' => $row->min_value,
                'max' => $row->max_value,
                'raw_text' => $row->raw_text,
                'source_url' => $row->source_url,
                'source_page' => $row->source_page,
                'version' => $row->document_version,
                'retrieved_on' => $row->retrieved_at->toDateString(),
                'confidence' => $row->confidence,
                'review_status' => $row->review_status->value,
                'reviewed_by' => $row->reviewed_by,
                'reviewed_on' => $row->reviewed_on?->toDateString(),
                'extracted_by' => $row->extracted_by,
                'removed' => $row->removed_at !== null,
            ]);
    }

    private function propertyLabel(string $property): string
    {
        return str_starts_with($property, 'fa:')
            ? __('reference_data.codex.properties.fatty_acid', ['code' => substr($property, 3)])
            : __("reference_data.codex.properties.{$property}");
    }
}
