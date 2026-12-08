<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\PubchemLookupStatus;
use App\Http\Filters\ListQuery;
use App\Models\PubchemCompound;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * E-04: what PubChem returned for each base substance (formula, molecular weight, names, CID) with the outcome of the lookup. A reference list to compare
 * with: our own values are not changed from here.
 */
final class PubchemListService
{
    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        return ListQuery::for(PubchemCompound::query(), $request)
            ->search(['cas', 'title', 'iupac_name', 'molecular_formula'], 'reference_data.pubchem.search_placeholder')
            ->select('status', PubchemLookupStatus::options(), column: 'lookup_status', labelKey: 'reference_data.pubchem.filters.status')
            ->select('applied', [
                ['value' => 'yes', 'labelKey' => 'reference_data.pubchem.applied.yes'],
                ['value' => 'no', 'labelKey' => 'reference_data.pubchem.applied.no'],
            ], labelKey: 'reference_data.pubchem.filters.applied', using: fn (Builder $query, string $value): Builder => $value === 'yes' ? $query->whereRaw("applied_fields <> '[]'::jsonb") : $query->whereRaw("applied_fields = '[]'::jsonb"))
            ->select('state', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.pubchem.filters.state', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['cas' => 'cas', 'title' => 'title', 'weight' => 'molecular_weight', 'retrieved' => 'retrieved_at'], default: 'cas', labelPrefix: 'reference_data.pubchem.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (PubchemCompound $row): array => [
                'id' => $row->getKey(),
                'cas' => $row->cas,
                'status' => $row->lookup_status->value,
                'status_label' => $row->lookup_status->label(),
                'cid' => $row->cid,
                'title' => $row->title,
                'iupac_name' => $row->iupac_name,
                'formula' => $row->molecular_formula,
                'weight' => $row->molecular_weight,
                'candidates' => array_map(fn (array $candidate): array => [
                    'cid' => $candidate['cid'], 'title' => $candidate['title'] ?? null, 'formula' => $candidate['molecular_formula'] ?? null, 'weight' => $candidate['molecular_weight'] ?? null, 'names_the_cas' => $candidate['names_the_cas'] ?? false,
                ], $row->candidates),
                'applied_fields' => $row->applied_fields,
                'source_url' => $row->source_url,
                'retrieved_on' => $row->retrieved_at->toDateString(),
                'confidence' => $row->confidence,
                'removed' => $row->removed_at !== null,
            ]);
    }
}
