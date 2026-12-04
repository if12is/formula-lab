<?php

namespace App\Actions\Landed;

use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Models\Shipment;
use App\Services\Purchase\PurchasePriceService;

/**
 * Makes the DRAFT of a shipment for a Sanad purchase: the header only, filled from the cached purchase (its supplier, invoice number, date, currency
 * and the link to the purchase), with the "Sanad purchases" system source as its document. No lines and no charges: converting an invoiced quantity
 * and price to kg is the engine's job and the freight and duty come from the person, so the shipment stays incomplete (no delivered cost) until a
 * person fills it in on its own page.
 */
final class CreateDraftShipmentFromPurchaseAction
{
    public function __construct(private readonly PurchasePriceService $purchases) {}

    public function __invoke(SanadPurchaseLine $first): Shipment
    {
        $supplier = $first->sanad_supplier_uuid === null ? null : SanadSupplier::query()->where('uuid', $first->sanad_supplier_uuid)->value('name');
        $label = $first->invoice_number ?? substr((string) $first->sanad_purchase_uuid, 0, 8);

        return Shipment::query()->create([
            'tenant_id' => $first->tenant_id,
            'reference' => config('landed.draft_reference_prefix').'-'.$label,
            'supplier_name' => $supplier,
            'supplier_ref' => $first->invoice_number,
            'sanad_purchase_uuid' => $first->sanad_purchase_uuid,
            'shipment_date' => $first->purchase_date->toDateString(),
            'currency' => $first->currency,
            'fx_mode' => Shipment::FX_TABLE,
            'source_id' => $this->purchases->source($first->tenant_id)->getKey(),
            'note' => __('landed.intake.draft.note'),
        ]);
    }
}
