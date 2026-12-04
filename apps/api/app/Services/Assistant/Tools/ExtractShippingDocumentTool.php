<?php

namespace App\Services\Assistant\Tools;

use App\Enums\Assistant\AssistantDataCategory;
use App\Enums\Shipping\ShippingDocumentStatus;
use App\Models\ShippingDocumentExtraction;
use App\Services\Shipping\ShippingDocumentDetailService;
use App\Support\Assistant\AssistantTool;
use App\Support\Assistant\Concerns\BuildsToolAnswers;
use App\Support\Assistant\ToolContext;

/**
 * Reports a supplier invoice or bill of lading the model has already read (P-12): the DRAFT shipment, field by field, each with the line it was
 * quoted from, and what the document did not give (`missing`). The reading itself is made on upload (ShippingDocumentService), where the file is, and
 * a person confirms it on the review screen: this tool never saves, confirms or reads a file, never adds or converts a figure, and a draft is
 * reported as an unconfirmed reading (L7) that no calculation reads. The landed cost comes only from `landed_cost` once a person confirmed the shipment.
 */
final class ExtractShippingDocumentTool implements AssistantTool
{
    use BuildsToolAnswers;

    public function __construct(private readonly ShippingDocumentDetailService $details) {}

    public function name(): string
    {
        return 'extract_shipping_document';
    }

    public function description(): string
    {
        return 'Report the draft shipment read from an uploaded supplier invoice or bill of lading, by extractionId. The figures are an UNCONFIRMED reading (L7), each with the document line it was quoted from: a person must confirm every row on the review screen before a shipment exists, and only then can landed_cost compute the delivered cost. Never present a draft figure as data, never add, convert or compute with it. missing lists what the document did not give or what the checks emptied.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'extractionId' => ['type' => 'string', 'description' => 'The id of the uploaded and read shipping document.'],
            ],
            'required' => ['extractionId'],
            'additionalProperties' => false,
        ];
    }

    public function dataCategories(array $input): array
    {
        return [AssistantDataCategory::SupplierDocument];
    }

    public function __invoke(array $input, ToolContext $context): array
    {
        $valid = $this->validated($input, ['extractionId' => ['required', 'uuid']]);
        $extraction = ShippingDocumentExtraction::query()->find($valid['extractionId']);

        if ($extraction === null) {
            return $this->missing([['property' => 'extractionId', 'reason' => 'ship_docs.not_found']]);
        }

        $confirmed = $extraction->status() === ShippingDocumentStatus::Confirmed;
        $missing = $confirmed ? [] : array_map(
            fn (array $gap): array => ['property' => $gap['property'], 'reason' => $gap['reason']],
            (array) $extraction->missing,
        );

        // The answer is ok either way: a draft exists. `missing` says what the document did not give, `warnings` that nothing is confirmed.
        return ['ok' => true, 'data' => $this->details->draft($extraction), 'missing' => $missing, 'warnings' => $confirmed ? [] : ['ship_docs.draft_unconfirmed']];
    }
}
