<?php

namespace App\Services\Landed;

use App\Enums\Landed\IntakeLandedState;
use App\Exceptions\Domain\EngineException;
use App\Models\Shipment;

/**
 * S-11: the landed cost of Sanad purchases, read from the shipments recorded against them (`shipments.sanad_purchase_uuid`). A purchase
 * may have several shipments; the newest one is the one shown. The figures are the engine's report of that shipment (ShipmentCostService),
 * untouched: a purchase with no shipment, or whose shipment the engine could not complete, shows no figure, never a zero and never the invoice price.
 */
final class IntakeLandedCostService
{
    public function __construct(private readonly ShipmentCostService $costs) {}

    /**
     * @param  list<string>  $purchaseUuids
     * @return array<string, array{state: IntakeLandedState, shipment: array{id: string, reference: string, href: string, count: int}|null, materials: array<string, array{value: string|null, confidence: string|null}>}>
     */
    public function forPurchases(array $purchaseUuids): array
    {
        $out = [];
        foreach ($purchaseUuids as $uuid) {
            $out[$uuid] = ['state' => IntakeLandedState::None, 'shipment' => null, 'materials' => []];
        }
        if ($purchaseUuids === []) {
            return $out;
        }

        $shipments = Shipment::query()->with('lines')->whereIn('sanad_purchase_uuid', $purchaseUuids)
            ->orderByDesc('shipment_date')->orderByDesc('created_at')->orderBy('id')->get()->groupBy('sanad_purchase_uuid');

        foreach ($shipments as $uuid => $group) {
            /** @var Shipment $shipment */
            $shipment = $group->first();
            $out[(string) $uuid]['shipment'] = [
                'id' => (string) $shipment->getKey(),
                'reference' => $shipment->reference,
                'href' => route('shipments.show', $shipment, false),
                'count' => $group->count(),
            ];

            try {
                $report = $this->costs->report($shipment);
            } catch (EngineException) {
                $out[(string) $uuid]['state'] = IntakeLandedState::Unavailable;

                continue;
            }

            $out[(string) $uuid]['state'] = ($report['ok'] ?? false) === true ? IntakeLandedState::Complete : IntakeLandedState::Incomplete;
            $rows = collect($report['lines'] ?? [])->keyBy('lineId');
            foreach ($shipment->lines as $line) {
                $row = $rows->get((string) $line->getKey());
                $out[(string) $uuid]['materials'][(string) $line->trade_material_id] = [
                    'value' => $row['deliveredUnitCostPerKg']['value'] ?? null,
                    'confidence' => $row['confidence'] ?? null,
                ];
            }
        }

        return $out;
    }
}
