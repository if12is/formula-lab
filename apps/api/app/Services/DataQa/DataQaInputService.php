<?php

namespace App\Services\DataQa;

use App\Models\MaterialComposition;
use App\Models\Price;
use App\Models\PropertyValue;
use App\Models\TradeMaterial;
use App\Services\Purchase\PurchasePriceService;
use App\Support\DecimalNormalizer;
use Illuminate\Support\Collection;

/**
 * P-06: gathers what the engine's data checks read, exactly as stored: each material's sourced property values, its composition and the flag
 * that says it is complete, its newest EGP-per-kg reference quote, and how each Sanad purchase line was priced (the engine's own purchase
 * verdicts). Nothing is converted, defaulted or judged here.
 */
final class DataQaInputService
{
    public function __construct(private readonly PurchasePriceService $purchases) {}

    /**
     * @param  Collection<int, TradeMaterial>  $materials
     * @return list<array<string, mixed>>
     */
    public function materials(Collection $materials): array
    {
        $ids = $materials->map(fn (TradeMaterial $material): string => $material->getKey())->all();
        $number = fn (mixed $value): ?string => $value === null ? null : DecimalNormalizer::normalize((string) $value);

        $properties = PropertyValue::query()->where('entity_type', 'trade_material')->whereIn('entity_id', $ids)->orderBy('created_at')->orderBy('id')->get()->groupBy('entity_id');
        $components = MaterialComposition::query()->whereIn('trade_material_id', $ids)->orderBy('created_at')->orderBy('id')->get()->groupBy('trade_material_id');
        $prices = Price::query()
            ->whereIn('trade_material_id', $ids)
            ->where('currency', 'EGP')
            ->where('per_unit', 'kg')
            ->orderByDesc('quoted_on')
            ->orderBy('confidence')
            ->orderBy('id')
            ->get()
            ->groupBy('trade_material_id');
        $reports = $this->purchases->reports($materials);

        return $materials->map(function (TradeMaterial $material) use ($properties, $components, $prices, $reports, $number): array {
            $id = $material->getKey();
            /** @var Price|null $price */
            $price = $prices->get($id, collect())->first();

            return [
                'materialId' => $id,
                'name' => $material->trade_name,
                'properties' => $properties->get($id, collect())->map(fn (PropertyValue $row): array => [
                    'id' => $row->getKey(),
                    'property' => $row->property,
                    'value' => $number($row->value),
                    'min' => $number($row->min),
                    'max' => $number($row->max),
                    'unit' => $row->unit,
                    'sourceId' => $row->source_id,
                    'confidence' => $row->confidence->value,
                    'validFrom' => $row->valid_from->toDateString(),
                ])->values()->all(),
                'composition' => [
                    'complete' => (bool) $material->composition_complete,
                    'components' => $components->get($id, collect())->map(fn (MaterialComposition $row): array => ['id' => $row->getKey(), 'pctWW' => $number($row->pct_ww)])->values()->all(),
                ],
                'referencePrice' => $price === null ? null : [
                    'id' => $price->getKey(),
                    'perKg' => $number($price->amount),
                    'sourceId' => $price->source_id,
                    'confidence' => $price->confidence->value,
                    'quotedOn' => $price->quoted_on->toDateString(),
                ],
                'purchaseLines' => array_map(fn (array $line): array => [
                    'lineId' => $line['lineId'],
                    'verdict' => $line['verdict'],
                    'reason' => $line['reason'],
                    'pricePerKg' => $line['pricePerKg'],
                ], $reports[$id]['lines'] ?? []),
            ];
        })->values()->all();
    }
}
