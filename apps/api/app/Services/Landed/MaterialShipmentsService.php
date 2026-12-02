<?php

namespace App\Services\Landed;

use App\Exceptions\Domain\EngineException;
use App\Models\Shipment;
use App\Models\TradeMaterial;

/**
 * The newest shipments that carried a material, each with the delivered cost per kg the engine worked out for it (or that it is incomplete),
 * for the price area of the material page. Nothing is worked out here: the figures are the engine's, the order is the shipment date.
 */
final class MaterialShipmentsService
{
    public function __construct(private ShipmentCostService $costs) {}

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, href: string}
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function present(TradeMaterial $material): array
    {
        $query = Shipment::query()->whereHas('lines', fn ($lines) => $lines->where('trade_material_id', $material->getKey()));
        $total = (clone $query)->count();
        $shipments = $query->with('lines')->orderByDesc('shipment_date')->orderByDesc('created_at')->orderBy('id')
            ->limit((int) config('landed.material_shipments_limit'))->get();

        $rows = $shipments->map(function (Shipment $shipment) use ($material): array {
            $report = $this->costs->report($shipment);
            $lineIds = $shipment->lines->where('trade_material_id', $material->getKey())->map(fn ($line): string => (string) $line->getKey())->all();
            $cost = collect($report['lines'])->first(fn (array $line): bool => in_array($line['lineId'], $lineIds, true));

            return [
                'id' => (string) $shipment->getKey(),
                'reference' => $shipment->reference,
                'shipment_date' => $shipment->shipment_date->toDateString(),
                'href' => route('shipments.show', $shipment, false),
                'complete' => ($report['ok'] ?? false) === true,
                'delivered_unit_cost' => $cost['deliveredUnitCostPerKg']['value'] ?? null,
                'confidence' => $cost['confidence'] ?? null,
            ];
        })->all();

        return [
            'rows' => $rows,
            'total' => $total,
            'href' => route('shipments.index', ['material' => $material->getKey()], false),
        ];
    }
}
