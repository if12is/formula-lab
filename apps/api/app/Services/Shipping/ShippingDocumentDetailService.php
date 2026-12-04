<?php

namespace App\Services\Shipping;

use App\Enums\Confidence;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Enums\Shipping\ShippingDocumentStatus;
use App\Enums\Shipping\ShippingFieldIssue;
use App\Models\ShippingDocumentExtraction;
use App\Models\TradeMaterial;
use App\Support\Currencies;

/** Read side of one shipping-document reading: the review screen's props and the draft the assistant tool reports. Pure reads. */
final class ShippingDocumentDetailService
{
    /** @return array<string, mixed> */
    public function page(ShippingDocumentExtraction $extraction): array
    {
        $extraction->load('uploader', 'events.user');
        $final = $extraction->events->first(fn ($event): bool => $event->status->isFinal());
        $draft = (array) $extraction->draft;

        return [
            'extraction' => [
                'id' => $extraction->getKey(),
                'status' => $extraction->status()->value,
                'kind' => $extraction->document_kind->value,
                'file' => [
                    'name' => $extraction->file_name,
                    'size' => $extraction->file_size,
                    'sha256' => $extraction->file_sha256,
                    'kind' => $extraction->file_mime === 'application/pdf' ? 'pdf' : 'image',
                    'url' => route('shipping-documents.file', $extraction, false),
                ],
                'text_check' => $extraction->text_check,
                'model' => $extraction->model,
                'created_at' => $extraction->created_at->toIso8601String(),
                'uploaded_by' => $extraction->uploader?->name,
            ],
            'header' => $draft['header'] ?? [],
            'lines' => collect((array) ($draft['lines'] ?? []))->map(fn (array $line, int $index): array => [
                'index' => $index + 1,
                'fields' => $line,
                'suggestedMaterial' => $this->suggestedMaterial($line['material']['value'] ?? null),
            ])->all(),
            'charges' => collect((array) ($draft['charges'] ?? []))->map(fn (array $charge, int $index): array => ['index' => $index + 1, 'fields' => $charge])->all(),
            'missing' => $extraction->missing,
            'issueLabels' => collect(ShippingFieldIssue::cases())->mapWithKeys(fn (ShippingFieldIssue $issue): array => [$issue->value => ['label' => $issue->label(), 'blocking' => $issue->blocking()]])->all(),
            'events' => $extraction->events->map(fn ($event): array => [
                'status' => $event->status->value,
                'user' => $event->user?->name,
                'occurred_at' => $event->occurred_at->toIso8601String(),
                'reason' => $event->reason,
            ])->all(),
            'decided' => $final === null ? null : [
                'shipment' => $final->shipment_id === null ? null : ['id' => $final->shipment_id, 'href' => route('shipments.show', $final->shipment_id, false)],
            ],
            'lookups' => [
                'chargeTypes' => ChargeType::options(),
                'allocationBases' => AllocationBasis::options(),
                'confidences' => Confidence::options(),
                'currencies' => Currencies::options(),
                'units' => array_map(fn (string $unit): array => ['value' => $unit, 'label' => $unit], ['kg', 'g', 'mg']),
            ],
            'urls' => [
                'index' => route('shipping-documents.index', [], false),
                'confirm' => route('shipping-documents.confirm', $extraction, false),
                'reject' => route('shipping-documents.reject', $extraction, false),
                'materialSearch' => route('materials.search', [], false),
            ],
        ];
    }

    /**
     * The draft as the assistant tool reports it: unconfirmed readings (L7), never data, with what the document did not give.
     *
     * @return array<string, mixed>
     */
    public function draft(ShippingDocumentExtraction $extraction): array
    {
        $status = $extraction->status();
        $draft = (array) $extraction->draft;
        $values = fn (array $fields): array => array_map(fn (array $field): array => [
            'value' => $field['value'],
            'quote' => $field['quote'],
            'readingConfidence' => $field['readingConfidence'],
            'issues' => $field['issues'],
        ], $fields);

        return [
            'extractionId' => $extraction->getKey(),
            'status' => $status->value,
            'confirmed' => $status === ShippingDocumentStatus::Confirmed,
            'documentKind' => $extraction->document_kind->value,
            'textCheck' => $extraction->text_check,
            'header' => $values((array) ($draft['header'] ?? [])),
            'lines' => array_map($values, (array) ($draft['lines'] ?? [])),
            'charges' => array_map($values, (array) ($draft['charges'] ?? [])),
            // An unconfirmed reading is L7: no calculation reads it, and it is not a shipment until a person confirms it.
            'confidence' => 'L7_estimate',
            'reviewUrl' => route('shipping-documents.show', $extraction, false),
        ];
    }

    /** @return array{id: string, name: string}|null The one material whose trade name is exactly the printed one (a suggestion the person confirms). */
    private function suggestedMaterial(?string $printed): ?array
    {
        if ($printed === null) {
            return null;
        }
        $matches = TradeMaterial::query()->whereRaw('lower(trade_name) = ?', [mb_strtolower($printed)])->limit(2)->get();

        return $matches->count() === 1 ? ['id' => (string) $matches[0]->getKey(), 'name' => $matches[0]->trade_name] : null;
    }
}
