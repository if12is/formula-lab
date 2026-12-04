<?php

namespace App\Services\Shipping;

use App\Enums\Shipping\ShippingDocumentKind;
use App\Enums\Shipping\ShippingDocumentStatus;
use App\Http\Filters\ListQuery;
use App\Models\ShippingDocumentExtraction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Read side of the shipping-document list: every reading with its reference, supplier, status (the latest event) and how many lines it holds; filtered, sorted and paginated. */
final class ShippingDocumentListService
{
    /**
     * The whole `list` prop for /shipping-documents.
     *
     * @return array<string, mixed>
     */
    public function list(Request $request): array
    {
        return ListQuery::for($this->listing(), $request)
            ->search(['file_name', 'reference', 'supplier', 'file_sha256'], 'ship_docs.search_placeholder')
            ->select('status', array_map(fn (ShippingDocumentStatus $status): array => ['value' => $status->value, 'labelKey' => "ship_docs.enums.status.{$status->value}"], ShippingDocumentStatus::cases()), labelKey: 'ship_docs.filters.status')
            ->select('document_kind', array_map(fn (ShippingDocumentKind $kind): array => ['value' => $kind->value, 'labelKey' => "ship_docs.enums.kind.{$kind->value}"], ShippingDocumentKind::cases()), labelKey: 'ship_docs.filters.kind')
            ->dateRange('created_at', labelKey: 'ship_docs.filters.created_at')
            ->sortable(['when' => 'created_at', 'reference' => 'reference', 'supplier' => 'supplier', 'status', 'lines' => 'line_count'], default: 'when', direction: 'desc', labelPrefix: 'ship_docs.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (ShippingDocumentExtraction $extraction): array => [
                'id' => $extraction->getKey(),
                'reference' => $extraction->getAttribute('reference'),
                'supplier' => $extraction->getAttribute('supplier'),
                'kind' => $extraction->document_kind->value,
                'file_name' => $extraction->file_name,
                'status' => $extraction->getAttribute('status'),
                'line_count' => (int) $extraction->getAttribute('line_count'),
                'missing_count' => (int) $extraction->getAttribute('missing_count'),
                'text_check' => $extraction->text_check,
                'created_at' => $extraction->created_at->toIso8601String(),
                'href' => route('shipping-documents.show', $extraction, false),
            ]);
    }

    /** @return Builder<ShippingDocumentExtraction> */
    private function listing(): Builder
    {
        $derived = ShippingDocumentExtraction::query()
            ->select('shipping_document_extractions.*')
            ->selectRaw("draft->'header'->'reference'->>'value' as reference")
            ->selectRaw("draft->'header'->'supplierName'->>'value' as supplier")
            ->selectRaw("jsonb_array_length(draft->'lines') as line_count")
            ->selectRaw('jsonb_array_length(missing) as missing_count')
            ->selectRaw('(select e.status from shipping_document_events e where e.shipping_document_extraction_id = shipping_document_extractions.id order by e.id desc limit 1) as status');

        return ShippingDocumentExtraction::query()->fromSub($derived, 'shipping_document_extractions');
    }
}
