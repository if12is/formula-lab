<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Http\Filters\ListQuery;
use App\Models\CosingEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The CosIng browser: entries of Annexes II to VI filtered by annex, name, CAS, INCI, EC number, update date and whether they are still in the file. */
final class CosingListService
{
    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        return ListQuery::for(CosingEntry::query(), $request)
            ->search(['chemical_name', 'inci_name', 'cas_raw', 'ec_raw', 'ref_number', 'iupac_name', 'product_type'], 'reference_data.cosing.search_placeholder')
            ->select('annex', CosingAnnex::class, labelKey: 'reference_data.cosing.filters.annex')
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.cosing.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->select('cas', [
                ['value' => 'with', 'labelKey' => 'reference_data.cosing.cas_with'],
                ['value' => 'without', 'labelKey' => 'reference_data.cosing.cas_without'],
            ], labelKey: 'reference_data.cosing.filters.cas', using: fn (Builder $query, string $value): Builder => $value === 'with' ? $query->whereJsonLength('cas_numbers', '>', 0) : $query->whereJsonLength('cas_numbers', 0))
            ->select('limit', [
                ['value' => 'number', 'labelKey' => 'reference_data.cosing.limit_number'],
                ['value' => 'text', 'labelKey' => 'reference_data.cosing.limit_text'],
                ['value' => 'none', 'labelKey' => 'reference_data.cosing.limit_none'],
            ], labelKey: 'reference_data.cosing.filters.limit', using: fn (Builder $query, string $value): Builder => match ($value) {
                'number' => $query->whereNotNull('max_percent'),
                'text' => $query->whereNull('max_percent')->whereNotNull('max_concentration_raw'),
                default => $query->whereNull('max_concentration_raw'),
            })
            ->dateRange('updated', 'updated_on', 'reference_data.cosing.filters.updated')
            ->sortable(['annex', 'ref' => 'ref_number', 'name' => 'chemical_name', 'updated' => 'updated_on'], default: 'annex', labelPrefix: 'reference_data.cosing.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (CosingEntry $entry): array => [
                'id' => $entry->getKey(),
                'annex' => $entry->annex->value,
                'ref' => $entry->ref_number,
                'name' => $entry->chemical_name,
                'inci' => $entry->inci_name,
                'cas' => $entry->cas_numbers,
                'cas_raw' => $entry->cas_raw,
                'ec' => $entry->ec_raw,
                'colour' => $entry->colour,
                'product_type' => $entry->product_type,
                'max_raw' => $entry->max_concentration_raw,
                'max_percent' => $entry->max_percent,
                'other' => $entry->other,
                'conditions' => $entry->conditions,
                'regulation' => $entry->regulation,
                'other_regulations' => $entry->other_regulations,
                'sccs' => $entry->sccs_opinions,
                'iupac' => $entry->iupac_name,
                'identified' => $entry->identified_ingredients,
                'cmr' => $entry->cmr,
                'updated_on' => $entry->updated_on?->toDateString(),
                'removed' => $entry->removed_at !== null,
                'version' => $entry->document_version,
                'retrieved_on' => $entry->retrieved_at->toDateString(),
                'confidence' => $entry->confidence,
                'source_url' => $entry->source_url,
            ]);
    }
}
