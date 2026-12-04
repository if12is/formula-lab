<?php

namespace App\Services\Costing;

use App\Enums\Landed\PriceBasis;
use App\Enums\SourceKind;
use App\Models\TradeMaterial;
use App\Services\Landed\DeliveredCostService;
use App\Services\Purchase\PurchasePriceService;
use App\Support\DecimalNormalizer;
use Illuminate\Support\Collection;

/**
 * F-13: the one place that decides which prices a material is costed with, so the cost report, the tier optimizer and the assistant all
 * answer the same question the same way. On the `quote` basis (the default) the stored price quotes stay as they are. On the `delivered`
 * basis a material's candidates are the delivered unit costs of the complete shipments that carry it (G-07); on the `purchases` basis they
 * are its actual weighted-average purchase price from Sanad (G-06). On either of those a material with nothing usable gets NO candidate, so
 * the engine reports the gap: there is never a silent fallback to a stored quote and never a zero. Nothing is computed, chosen or rounded here.
 */
final class PriceBasisQuoteService
{
    public function __construct(
        private readonly DeliveredCostService $deliveredCosts,
        private readonly PurchasePriceService $purchasePrices,
    ) {}

    /**
     * @param  Collection<int|string, TradeMaterial>  $materials  The materials the options are about, keyed or not by id.
     * @param  array<string, array<string, mixed>>  $options  MaterialOptionService::forMaterials(), keyed by material id.
     * @return array<string, array<string, mixed>> The same options with `prices` replaced according to the basis.
     */
    public function apply(Collection $materials, array $options, PriceBasis $basis, ?string $from = null, ?string $to = null): array
    {
        if ($basis === PriceBasis::Quote) {
            return $options;
        }

        $replacement = $basis === PriceBasis::Delivered
            ? $this->deliveredCosts->quotesFor(array_map('strval', array_keys($options)))
            : $this->purchaseQuotes($materials->keyBy(fn (TradeMaterial $material): string => (string) $material->getKey()), $from, $to);

        foreach ($options as $materialId => $option) {
            $options[$materialId]['prices'] = $replacement[$materialId] ?? [];
        }

        return $options;
    }

    /**
     * G-06: each material's actual weighted-average purchase price (the engine's report) as one synthetic quote. A material whose price
     * is missing (no purchases, a unit without a declared conversion, not linked) gets no quote.
     *
     * @param  Collection<string, TradeMaterial>  $materials
     * @return array<string, list<array<string, mixed>>>
     */
    private function purchaseQuotes(Collection $materials, ?string $from, ?string $to): array
    {
        $quotes = [];
        foreach ($this->purchasePrices->reports($materials, $from, $to) as $materialId => $report) {
            $price = $report['price'] ?? null;
            if (($report['ok'] ?? false) !== true || $price === null) {
                continue;
            }
            $source = $this->purchasePrices->source($materials->get($materialId)?->tenant_id);
            $quotes[(string) $materialId][] = [
                'id' => 'purchase:'.$materialId,
                'amount' => DecimalNormalizer::normalize($price['value']),
                'currency' => 'EGP',
                'per_unit' => 'kg',
                'quoted_on' => $price['validFrom'],
                'source_id' => $price['sourceId'],
                'source_title' => SourceKind::SanadPurchases->label().' · '.$source->title,
                'confidence' => $price['confidence'],
                'fx' => null,
                'basis' => PriceBasis::Purchases->value,
            ];
        }

        return $quotes;
    }
}
