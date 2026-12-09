<?php

namespace App\Services\Landed;

use App\Exceptions\Domain\EngineException;
use App\Models\Shipment;
use App\Support\DecimalNormalizer;

/**
 * The delivered unit cost of materials, as price quotes the cost report can cost with when it is asked to (never otherwise: the report's
 * default is the stored price quotes). Each shipment line whose delivered cost the engine could complete (every gap closed) becomes one
 * quote-shaped candidate in EGP per kg, dated on its shipment, with the source of its document and the engine's confidence (the weakest of
 * its inputs). The engine's resolveValue then picks among them like among any quotes; nothing is chosen, converted or rounded here.
 * A shipment whose cost is incomplete offers nothing for its materials, and the report says so as a gap.
 */
final class DeliveredCostService
{
    public function __construct(private ShipmentCostService $costs) {}

    /**
     * @param  list<string>  $materialIds
     * @return array<string, list<array<string, mixed>>> Quote-shaped candidates by material id, every requested material present.
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function quotesFor(array $materialIds): array
    {
        $quotes = array_fill_keys($materialIds, []);
        if ($materialIds === []) {
            return $quotes;
        }

        $shipments = Shipment::query()
            ->with(['source', 'lines'])
            ->whereHas('lines', fn ($query) => $query->whereIn('trade_material_id', $materialIds))
            ->orderByDesc('shipment_date')->orderByDesc('created_at')->orderBy('id')
            ->get();

        $reports = $this->costs->reports($shipments);

        foreach ($shipments as $shipment) {
            $report = $reports[(string) $shipment->getKey()];
            if (($report['ok'] ?? false) !== true) {
                continue;
            }
            $rows = collect($report['lines'])->keyBy('lineId');

            foreach ($shipment->lines as $line) {
                $materialId = (string) $line->trade_material_id;
                $cost = $rows->get((string) $line->getKey());
                if (! in_array($materialId, $materialIds, true) || $cost === null || $cost['deliveredUnitCostPerKg'] === null) {
                    continue;
                }
                $source = $line->source ?? $shipment->source;
                $quotes[$materialId][] = [
                    'id' => (string) $line->getKey(),
                    'amount' => DecimalNormalizer::normalize($cost['deliveredUnitCostPerKg']['value']),
                    'currency' => 'EGP',
                    'per_unit' => 'kg',
                    'quoted_on' => $shipment->shipment_date->toDateString(),
                    'source_id' => (string) $source->getKey(),
                    'source_title' => $shipment->reference.' · '.$source->title,
                    'confidence' => $cost['confidence'],
                    'fx' => null,
                    'basis' => 'delivered',
                    'shipment' => ['id' => (string) $shipment->getKey(), 'reference' => $shipment->reference],
                ];
            }
        }

        return $quotes;
    }
}
