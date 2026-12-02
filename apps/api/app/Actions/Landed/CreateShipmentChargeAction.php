<?php

namespace App\Actions\Landed;

use App\Models\Shipment;
use App\Models\ShipmentCharge;

/** Adds a charge to a shipment, after its last charge. */
final class CreateShipmentChargeAction
{
    /** @param  array<string, mixed>  $data */
    public function __invoke(Shipment $shipment, array $data): ShipmentCharge
    {
        $position = $shipment->charges()->max('position');

        return $shipment->charges()->create([...$data, 'position' => $position === null ? 0 : (int) $position + 1]);
    }
}
