<?php

namespace App\Services\Purchase;

use App\Enums\SourceKind;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\Source;
use App\Models\TradeMaterial;
use App\Support\DecimalNormalizer;
use App\Support\Engine\EngineRunner;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * G-06: the bridge between the Sanad purchase mirror and the engine's weighted-average purchase price. It only shapes inputs (the
 * material's purchase lines, the unit factors Sanad declares on the product, the window) and hands the engine's report back;
 * nothing is priced in PHP. A material with no Sanad product link is a named gap, not a price.
 */
final class PurchasePriceService
{
    public function __construct(private readonly EngineRunner $engine) {}

    /**
     * One engine run for any number of materials. The window is inclusive and either end may be empty (open).
     *
     * @param  Collection<int|string, TradeMaterial>  $materials
     * @return array<string, array<string, mixed>> The engine's report per material id.
     */
    public function reports(Collection $materials, ?string $from = null, ?string $to = null): array
    {
        $linked = $materials->filter(fn (TradeMaterial $material): bool => $material->sanad_product_uuid !== null);
        $reports = [];

        foreach ($materials->diffKeys($linked) as $material) {
            $reports[$material->getKey()] = $this->notLinked($material);
        }

        if ($linked->isNotEmpty()) {
            $lines = SanadPurchaseLine::query()
                ->whereIn('sanad_product_uuid', $linked->pluck('sanad_product_uuid')->unique()->all())
                ->orderBy('purchase_date')->orderBy('sanad_uuid')
                ->get()
                ->groupBy('sanad_product_uuid');
            $products = SanadProduct::query()->whereIn('uuid', $linked->pluck('sanad_product_uuid')->unique()->all())->get()->keyBy('uuid');

            $items = $linked->map(fn (TradeMaterial $material): array => $this->engineInput(
                $material,
                $this->ownProduct($material, $products->get($material->sanad_product_uuid)),
                $lines->get($material->sanad_product_uuid, collect())->filter(fn (SanadPurchaseLine $line): bool => $material->tenant_id === null || $line->tenant_id === $material->tenant_id),
                $from,
                $to,
            ))->values();

            $answer = $this->engine->run('purchase-price', ['kind' => 'purchase-price', 'items' => $items->all()]);
            foreach ($answer['reports'] as $report) {
                $reports[$report['materialId']] = $report;
            }
        }

        return $reports;
    }

    /** The system source that stands for "Sanad purchases" on a cost line of this tenant (created once). */
    public function source(?string $tenantId): Source
    {
        return Source::query()->firstOrCreate(
            ['tenant_id' => $tenantId, 'kind' => SourceKind::SanadPurchases->value],
            ['title' => (string) config('purchasing.source_title'), 'retrieved_at' => now()->toDateString()],
        );
    }

    /**
     * @param  Collection<int, SanadPurchaseLine>  $lines
     * @return array<string, mixed>
     */
    private function engineInput(TradeMaterial $material, ?SanadProduct $product, Collection $lines, ?string $from, ?string $to): array
    {
        $conversions = [];
        foreach ((array) $product?->units as $unit) {
            if (isset($unit['uom_name'], $unit['conversion_factor'])) {
                $conversions[(string) $unit['uom_name']] = DecimalNormalizer::normalize((string) $unit['conversion_factor']);
            }
        }
        $baseKg = config('purchasing.base_unit_kg')[Str::lower(trim((string) $product?->uom))] ?? null;
        $number = fn (mixed $value): ?string => $value === null ? null : DecimalNormalizer::normalize((string) $value);

        return array_filter([
            'materialId' => $material->getKey(),
            'baseUom' => $product?->uom,
            'baseUomKg' => $baseKg,
            'conversions' => (object) $conversions,
            'window' => (object) array_filter(['from' => $from, 'to' => $to]),
            'sourceId' => $this->source($material->tenant_id)->getKey(),
            'lines' => $lines->map(fn (SanadPurchaseLine $line): array => array_filter([
                'lineId' => $line->sanad_uuid,
                'purchaseId' => $line->sanad_purchase_uuid,
                'purchaseDate' => $line->purchase_date->toDateString(),
                'status' => $line->purchase_status,
                'uom' => $line->purchase_uom,
                'quantity' => $number($line->quantity),
                'receivedQuantity' => $number($line->received_quantity),
                'baseQuantity' => $number($line->base_quantity),
                'unitCost' => $number($line->unit_cost),
                'discountAmount' => $number($line->discount_amount),
                'currency' => $line->currency,
            ], fn (mixed $value): bool => $value !== null))->values()->all(),
        ], fn (mixed $value): bool => $value !== null);
    }

    /** A material with a tenant only reads that tenant's mirror; a Sanad uuid is globally unique, so a material with none reads by uuid. */
    private function ownProduct(TradeMaterial $material, ?SanadProduct $product): ?SanadProduct
    {
        return $product !== null && ($material->tenant_id === null || $product->tenant_id === $material->tenant_id) ? $product : null;
    }

    /** @return array<string, mixed> */
    private function notLinked(TradeMaterial $material): array
    {
        return [
            'ok' => false,
            'materialId' => $material->getKey(),
            'price' => null,
            'displayPrice' => null,
            'totals' => null,
            'trace' => null,
            'lines' => [],
            'missing' => [['materialId' => $material->getKey(), 'property' => 'purchase_price', 'reason' => 'purchase.not_linked']],
            'warnings' => [],
        ];
    }
}
