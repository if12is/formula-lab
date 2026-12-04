<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\ReviewStatus;
use App\Http\Filters\ListQuery;
use App\Models\DidEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** E-05: the DID list 2023 Part A entries typed in from the list, with their parameters, source page, confidence and review flag. */
final class DidListService
{
    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        return ListQuery::for(DidEntry::query(), $request)
            ->search(['name', 'did_number', 'cas_raw'], 'reference_data.did.search_placeholder')
            ->select('review', ReviewStatus::class, column: 'review_status', labelKey: 'reference_data.did.filters.review')
            ->select('cas', [
                ['value' => 'with', 'labelKey' => 'reference_data.did.cas.with'],
                ['value' => 'without', 'labelKey' => 'reference_data.did.cas.without'],
            ], labelKey: 'reference_data.did.filters.cas', using: fn (Builder $query, string $value): Builder => $value === 'with' ? $query->whereNotNull('cas_raw') : $query->whereNull('cas_raw'))
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.did.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['name' => 'name', 'number' => 'did_number', 'retrieved' => 'retrieved_at'], default: 'name', labelPrefix: 'reference_data.did.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (DidEntry $row): array => [
                'id' => $row->getKey(),
                'did_number' => $row->did_number,
                'name' => $row->name,
                'cas' => $row->cas_numbers,
                'cas_raw' => $row->cas_raw,
                'ec' => $row->ec_raw,
                'parameters' => collect($row->parameters)->map(fn (array $parameter, string $code): array => ['code' => $code] + $parameter)->values()->all(),
                'source_url' => $row->source_url,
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
}
