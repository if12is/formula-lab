<?php

namespace App\Services\Landed;

use App\Enums\Landed\IntakeLandedState;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Models\TradeMaterial;
use App\Support\Coa\LotCoaSql;
use App\Support\DecimalNormalizer;
use Illuminate\Support\Collection;

/**
 * S-11, one Sanad purchase at intake: for each line, the material, the lot, what the invoice said, the delivered cost the engine worked out
 * from the shipment recorded for the purchase (or why there is none) and the state of the certificate of analysis of the lot, with where to
 * open or upload it. Read-only over the Sanad cache; the figures are the engine's and are passed through untouched.
 */
final class IntakeDetailService
{
    public function __construct(private readonly IntakeLandedCostService $landed) {}

    /**
     * @return array<string, mixed>|null Null when no cached line belongs to that purchase.
     */
    public function page(string $purchaseUuid): ?array
    {
        $lines = SanadPurchaseLine::query()
            ->select('sanad_purchase_lines.*')
            ->selectRaw(LotCoaSql::status('sanad_purchase_lines').' as coa_status')
            ->selectRaw(LotCoaSql::id('sanad_purchase_lines').' as coa_id')
            ->where('sanad_purchase_uuid', $purchaseUuid)
            ->orderBy('sanad_uuid')
            ->get();
        if ($lines->isEmpty()) {
            return null;
        }

        $first = $lines->first();
        $landed = $this->landed->forPurchases([$purchaseUuid])[$purchaseUuid];
        $materials = TradeMaterial::query()->whereIn('sanad_product_uuid', $lines->pluck('sanad_product_uuid')->unique()->all())->orderBy('trade_name')->get()->unique('sanad_product_uuid')->keyBy('sanad_product_uuid');
        $products = SanadProduct::query()->whereIn('uuid', $lines->pluck('sanad_product_uuid')->unique()->all())->pluck('name', 'uuid');
        $supplier = $first->sanad_supplier_uuid === null ? null : SanadSupplier::query()->where('uuid', $first->sanad_supplier_uuid)->value('name');
        $status = (string) $first->purchase_status;

        return [
            'purchase' => [
                'uuid' => $purchaseUuid,
                'invoice_number' => $first->invoice_number,
                'purchase_date' => $first->purchase_date->toDateString(),
                'status' => $status,
                'status_label' => trans()->has("purchase_prices.status.{$status}") ? __("purchase_prices.status.{$status}") : $status,
                'supplier' => $supplier,
            ],
            'landed' => [
                'state' => $landed['state']->value,
                'shipment' => $landed['shipment'],
                'record_href' => route('shipments.index', ['purchase' => $purchaseUuid], false),
            ],
            // By material name then lot: the cache has no line order, and a page that reshuffles between loads is hard to check against the invoice.
            'lines' => $lines->map(fn (SanadPurchaseLine $line): array => $this->line($line, $materials, $products, $landed))
                ->sortBy([fn (array $a, array $b): int => strcmp((string) ($a['material']['name'] ?? $a['product'] ?? ''), (string) ($b['material']['name'] ?? $b['product'] ?? '')), fn (array $a, array $b): int => strcmp((string) $a['lot'], (string) $b['lot']), fn (array $a, array $b): int => strcmp($a['id'], $b['id'])])
                ->values()->all(),
            'urls' => ['list' => route('shipments.intake.index', [], false), 'coa' => route('coa.index', [], false)],
        ];
    }

    /**
     * What the new-shipment form starts with when it is opened from a purchase: the link to the Sanad purchase, its supplier, invoice number,
     * date and currency, as the cache has them. Nothing is guessed: the shipment's own reference and the document stay for the person to fill.
     *
     * @return array<string, string|null>|null Null when no cached line belongs to that purchase.
     */
    public function shipmentPrefill(string $purchaseUuid): ?array
    {
        $first = SanadPurchaseLine::query()->where('sanad_purchase_uuid', $purchaseUuid)->orderBy('sanad_uuid')->first();
        if ($first === null) {
            return null;
        }

        return [
            'sanad_purchase_uuid' => $purchaseUuid,
            'supplier_name' => $first->sanad_supplier_uuid === null ? null : SanadSupplier::query()->where('uuid', $first->sanad_supplier_uuid)->value('name'),
            'supplier_ref' => $first->invoice_number,
            'shipment_date' => $first->purchase_date->toDateString(),
            'currency' => $first->currency,
        ];
    }

    /**
     * @param  Collection<string, TradeMaterial>  $materials
     * @param  Collection<string, string>  $products
     * @param  array{state: IntakeLandedState, shipment: array<string, mixed>|null, materials: array<string, array{value: string|null, confidence: string|null}>}  $landed
     * @return array<string, mixed>
     */
    private function line(SanadPurchaseLine $line, Collection $materials, Collection $products, array $landed): array
    {
        $material = $materials->get($line->sanad_product_uuid);
        $number = fn (mixed $value): ?string => $value === null ? null : DecimalNormalizer::normalize((string) $value);
        $onShipment = $material === null ? null : ($landed['materials'][(string) $material->getKey()] ?? null);
        $coaStatus = $line->getAttribute('coa_status');

        return [
            'id' => $line->sanad_uuid,
            'product' => $products->get($line->sanad_product_uuid),
            'material' => $material === null ? null : ['id' => (string) $material->getKey(), 'name' => $material->trade_name, 'href' => route('materials.show', ['material' => $material->getKey(), 'tab' => 'prices'], false)],
            'lot' => $line->batch_number,
            'quantity' => $number($line->quantity),
            'received_quantity' => $number($line->received_quantity),
            'uom' => $line->purchase_uom,
            'unit_cost' => $number($line->unit_cost),
            'currency' => $line->currency,
            // `none`: no shipment for the purchase; `not_on_shipment`: the shipment does not carry this material; else the engine's own state.
            'delivered' => [
                'state' => $landed['state'] === IntakeLandedState::None ? 'none' : ($material === null ? 'no_material' : ($onShipment === null ? 'not_on_shipment' : $landed['state']->value)),
                'value' => $landed['state'] === IntakeLandedState::Complete ? ($onShipment['value'] ?? null) : null,
                'confidence' => $landed['state'] === IntakeLandedState::Complete ? ($onShipment['confidence'] ?? null) : null,
            ],
            // `no_material`: the product is not linked to a material; `no_lot`: the line has no batch number to match; else the certificate's own state or `none`.
            'coa' => [
                'state' => $material === null ? 'no_material' : ($line->batch_number === null || trim($line->batch_number) === '' ? 'no_lot' : ($coaStatus ?? 'none')),
                'href' => $line->getAttribute('coa_id') === null ? null : route('coa.show', $line->getAttribute('coa_id'), false),
                'upload_href' => $material === null ? null : route('coa.index', ['trade_material_id' => $material->getKey(), 'upload' => 1], false),
            ],
        ];
    }
}
