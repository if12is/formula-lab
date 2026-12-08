<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\SoapCodexVerdict;
use App\Enums\ReferenceData\SoapOilCategory;
use App\Http\Filters\ListQuery;
use App\Models\SoapOilRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * E-08: the soapformulator.com oil records with the automatic Codex comparison of each (SoapCodexComparisonService). Filters by category, by how the record
 * stands against Codex, by whether its own primary document is a Codex standard and by the publisher's cautions; the state lives in the URL.
 */
final class SoapOilListService
{
    public function __construct(private SoapCodexComparisonService $comparison) {}

    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        $comparisons = $this->comparison->compareAll();
        $keysWith = fn (SoapCodexVerdict $verdict): array => array_keys(array_filter($comparisons, fn (array $row): bool => $row['verdict'] === $verdict));

        return ListQuery::for(SoapOilRecord::query(), $request)
            ->search(['name', 'oil_key', 'inci'], 'reference_data.soap.search_placeholder')
            ->select('category', SoapOilCategory::options(), labelKey: 'reference_data.soap.filters.category')
            ->select('codex', array_map(fn (SoapCodexVerdict $verdict): array => ['value' => $verdict->value, 'label' => $verdict->label()], SoapCodexVerdict::cases()), labelKey: 'reference_data.soap.filters.codex',
                using: fn (Builder $query, string $value): Builder => ($verdict = SoapCodexVerdict::tryFrom($value)) === null ? $query : $query->whereIn('oil_key', $keysWith($verdict)))
            ->select('primary', [
                ['value' => 'codex', 'labelKey' => 'reference_data.soap.primary.codex'],
                ['value' => 'other', 'labelKey' => 'reference_data.soap.primary.other'],
            ], labelKey: 'reference_data.soap.filters.primary', using: fn (Builder $query, string $value): Builder => $query->where('primary_is_codex', $value === 'codex'))
            ->select('caution', [
                ['value' => 'disputed', 'labelKey' => 'reference_data.soap.caution.disputed'],
                ['value' => 'not_for_soap', 'labelKey' => 'reference_data.soap.caution.not_for_soap'],
                ['value' => 'none', 'labelKey' => 'reference_data.soap.caution.none'],
            ], labelKey: 'reference_data.soap.filters.caution', using: fn (Builder $query, string $value): Builder => match ($value) {
                'disputed' => $query->whereNotNull('disputed_note'),
                'not_for_soap' => $query->whereNotNull('not_for_soap_note'),
                default => $query->whereNull('disputed_note')->whereNull('not_for_soap_note'),
            })
            ->select('sap', [
                ['value' => 'with', 'labelKey' => 'reference_data.soap.sap.with'],
                ['value' => 'without', 'labelKey' => 'reference_data.soap.sap.without'],
            ], labelKey: 'reference_data.soap.filters.sap', using: fn (Builder $query, string $value): Builder => $value === 'with'
                ? $query->where(fn (Builder $inner) => $inner->whereNotNull('sap_min')->orWhereNotNull('sap_typical')->orWhereNotNull('sap_max'))
                : $query->whereNull('sap_min')->whereNull('sap_typical')->whereNull('sap_max'))
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.soap.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['name' => 'name', 'category' => 'category', 'sap' => 'sap_max', 'iodine' => 'iodine_max', 'retrieved' => 'retrieved_at'], default: 'name', labelPrefix: 'reference_data.soap.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(function (SoapOilRecord $row) use ($comparisons): array {
                $comparison = $comparisons[$row->oil_key] ?? null;

                return [
                    'id' => $row->getKey(),
                    'key' => $row->oil_key,
                    'name' => $row->name,
                    'category' => $row->category->value,
                    'category_label' => $row->category->label(),
                    'inci' => $row->inci,
                    'cas' => $row->cas,
                    'sap' => ['min' => $row->sap_min, 'max' => $row->sap_max, 'typical' => $row->sap_typical],
                    'iodine' => ['min' => $row->iodine_min, 'max' => $row->iodine_max, 'typical' => $row->iodine_typical],
                    'fatty_acid_count' => count($row->fatty_acids),
                    'disputed_note' => $row->disputed_note,
                    'not_for_soap_note' => $row->not_for_soap_note,
                    'primary' => [
                        'publisher' => $row->primary_publisher, 'document' => $row->primary_document, 'url' => $row->primary_url, 'date' => $row->primary_date, 'is_codex' => $row->primary_is_codex,
                    ],
                    // A removed record is not compared (it is no longer in the file), so it has no verdict.
                    'verdict' => $row->removed_at !== null || $comparison === null ? null : $comparison['verdict']->value,
                    'verdict_label' => $row->removed_at !== null || $comparison === null ? null : $comparison['verdict']->label(),
                    'comparison' => $row->removed_at !== null || $comparison === null ? [] : $this->presentItems($comparison['items']),
                    'source_url' => $row->source_url,
                    'retrieved_on' => $row->retrieved_at->toDateString(),
                    'confidence' => $row->confidence,
                    'removed' => $row->removed_at !== null,
                ];
            });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function presentItems(array $items): array
    {
        return array_map(fn (array $item): array => [
            'property' => $item['property'],
            'property_label' => str_starts_with($item['property'], 'fa:')
                ? __('reference_data.codex.properties.fatty_acid', ['code' => substr($item['property'], 3)])
                : __("reference_data.codex.properties.{$item['property']}"),
            'verdict' => $item['verdict']->value,
            'verdict_label' => $item['verdict']->label(),
            'soap' => $item['soap'],
            'codex' => $item['codex'],
        ], $items);
    }
}
