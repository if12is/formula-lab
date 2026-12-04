<?php

namespace App\Actions\Shipping;

use App\Enums\Shipping\ShippingDocumentStatus;
use App\Enums\SourceKind;
use App\Exceptions\Domain\ShippingDocumentException;
use App\Models\Shipment;
use App\Models\ShippingDocumentEvent;
use App\Models\ShippingDocumentExtraction;
use App\Services\Landed\ShipmentService;
use App\Services\Material\SourceService;
use App\Support\DecimalNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * A person confirms a reading: the rows they accepted (with the figures they confirmed or typed) become a real shipment with its lines and
 * charges, through the shipment service (the one write path), under a supplier-invoice source that points back at this reading. The confidence
 * of the figures and each charge's allocation basis are the person's choice: the document states neither. Nothing is computed here: the landed
 * cost of the new shipment is the engine's, shown on the shipment screen. The decision of every row is kept in the confirming event.
 */
final class ConfirmShippingDocumentAction
{
    public function __construct(
        private readonly SourceService $sources,
        private readonly ShipmentService $shipments,
    ) {}

    /**
     * @param  array{reference: string, supplier_name: string|null, supplier_ref: string|null, shipment_date: string, currency: string, confidence: string}  $header
     * @param  list<array<string, mixed>>  $lines  Each: index (1-based, as in the draft), decision, and for an accepted one trade_material_id, quantity, unit, unit_price, packages.
     * @param  list<array<string, mixed>>  $charges  Each: index, decision, and for an accepted one type, amount, currency, allocation_basis, vat_base.
     *
     * @throws ShippingDocumentException When it was already decided, no line was accepted or a row is not of this draft.
     */
    public function __invoke(ShippingDocumentExtraction $extraction, array $header, array $lines, array $charges, ?int $userId): ShippingDocumentEvent
    {
        return DB::transaction(function () use ($extraction, $header, $lines, $charges, $userId): ShippingDocumentEvent {
            ShippingDocumentExtraction::query()->whereKey($extraction->getKey())->lockForUpdate()->firstOrFail();

            $status = $extraction->status();
            if ($status->isFinal()) {
                throw ShippingDocumentException::alreadyDecided($status->value);
            }

            $acceptedLines = array_values(array_filter($lines, fn (array $row): bool => $row['decision'] === 'accept'));
            if ($acceptedLines === []) {
                throw ShippingDocumentException::nothingAccepted();
            }

            $draft = (array) $extraction->draft;
            $draftLines = (array) ($draft['lines'] ?? []);
            $draftCharges = (array) ($draft['charges'] ?? []);

            $source = $this->sources->create([
                'tenant_id' => $extraction->tenant_id,
                'kind' => SourceKind::SupplierInvoice->value,
                'title' => __('ship_docs.source_title', ['reference' => $header['reference'], 'supplier' => $header['supplier_name'] ?? __('ship_docs.supplier_unknown'), 'hash' => substr($extraction->file_sha256, 0, 8)]),
                'url' => route('shipping-documents.show', $extraction),
                'retrieved_at' => $header['shipment_date'],
            ]);

            $shipment = $this->shipments->create([
                'tenant_id' => $extraction->tenant_id,
                'reference' => $header['reference'],
                'supplier_name' => $header['supplier_name'] ?? null,
                'supplier_ref' => $header['supplier_ref'] ?? null,
                'shipment_date' => $header['shipment_date'],
                'currency' => $header['currency'],
                'fx_mode' => Shipment::FX_TABLE,
                'source_id' => $source->getKey(),
                'note' => null,
            ]);

            $record = ['lines' => [], 'charges' => []];
            foreach ($lines as $row) {
                $original = $draftLines[$row['index'] - 1] ?? throw ShippingDocumentException::rowNotOfDraft();
                $entry = ['index' => $row['index'], 'decision' => $row['decision']];
                if ($row['decision'] === 'accept') {
                    $data = [
                        'trade_material_id' => $row['trade_material_id'],
                        'quantity' => $row['quantity'],
                        'unit' => $row['unit'],
                        'unit_price' => $row['unit_price'],
                        'packages' => $row['packages'] ?? null,
                    ];
                    $created = $this->shipments->addLine($shipment, [...$data, 'tenant_id' => $extraction->tenant_id, 'confidence' => $header['confidence'], 'source_id' => $source->getKey()]);
                    $entry += $data + ['shipment_line_id' => $created->getKey(), 'edited' => $this->edited($original, ['quantity' => $data['quantity'], 'unit' => $data['unit'], 'unitPrice' => $data['unit_price'], 'packages' => $data['packages']])];
                }
                $record['lines'][] = $entry;
            }

            foreach ($charges as $row) {
                $original = $draftCharges[$row['index'] - 1] ?? throw ShippingDocumentException::rowNotOfDraft();
                $entry = ['index' => $row['index'], 'decision' => $row['decision']];
                if ($row['decision'] === 'accept') {
                    $data = [
                        'type' => $row['type'],
                        'amount' => $row['amount'],
                        'currency' => $row['currency'],
                        'allocation_basis' => $row['allocation_basis'],
                        'vat_base' => (bool) ($row['vat_base'] ?? false),
                    ];
                    $created = $this->shipments->addCharge($shipment, [...$data, 'tenant_id' => $extraction->tenant_id, 'mode' => 'amount', 'confidence' => $header['confidence'], 'source_id' => $source->getKey()]);
                    $entry += $data + ['shipment_charge_id' => $created->getKey(), 'edited' => $this->edited($original, ['type' => $data['type'], 'amount' => $data['amount'], 'currency' => $data['currency']])];
                }
                $record['charges'][] = $entry;
            }

            return ShippingDocumentEvent::query()->create([
                'shipping_document_extraction_id' => $extraction->getKey(),
                'status' => ShippingDocumentStatus::Confirmed,
                'user_id' => $userId,
                'occurred_at' => now(),
                'decisions' => ['header' => $header, 'source_id' => $source->getKey(), ...$record],
                'shipment_id' => $shipment->getKey(),
            ]);
        });
    }

    /**
     * Whether the person changed any figure of what the model read (a figure the model left empty and the person typed counts as a change).
     *
     * @param  array<string, array<string, mixed>>  $original  The draft row.
     * @param  array<string, string|null>  $final
     */
    private function edited(array $original, array $final): bool
    {
        foreach ($final as $name => $value) {
            $read = $original[$name]['value'] ?? null;
            $same = $read === null || $value === null
                ? $read === $value
                : (DecimalNormalizer::isValid((string) $read) && DecimalNormalizer::isValid((string) $value)
                    ? DecimalNormalizer::normalize((string) $read) === DecimalNormalizer::normalize((string) $value)
                    : $read === $value);
            if (! $same) {
                return true;
            }
        }

        return false;
    }
}
