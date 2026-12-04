<?php

namespace App\Actions\Material;

use App\Enums\Confidence;
use App\Models\Price;
use App\Models\TradeMaterial;
use App\Support\Currencies;

/** Inserts one dated reference price quote (per kilogram, in the currency it was quoted in; EGP unless told otherwise) for a trade material. */
final class CreatePriceAction
{
    /**
     * @param  array{amount: string, currency?: string|null, quoted_on: string, source_id: string, confidence: Confidence|string}  $data
     * @param  array{id?: string, tenant_id?: string|null, fx_rate?: string|null, fx_source?: string|null}  $overrides  Given only by the desktop sync (V-07): a quote made offline keeps its id, its tenant and the rate it recorded.
     */
    public function __invoke(TradeMaterial $material, array $data, ?int $userId = null, array $overrides = []): Price
    {
        $price = new Price([
            ...$data,
            'currency' => $data['currency'] ?? Currencies::base(),
            'tenant_id' => array_key_exists('tenant_id', $overrides) ? $overrides['tenant_id'] : $material->tenant_id,
            'trade_material_id' => $material->getKey(),
            'per_unit' => config('formula.price.per_unit'),
            'fx_rate' => $overrides['fx_rate'] ?? null,
            'fx_source' => $overrides['fx_source'] ?? null,
            'created_by' => $userId,
        ]);
        if (isset($overrides['id'])) {
            $price->setAttribute($price->getKeyName(), $overrides['id']);
        }
        $price->save();

        return $price;
    }
}
