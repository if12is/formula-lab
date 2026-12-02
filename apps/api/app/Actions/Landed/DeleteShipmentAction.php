<?php

namespace App\Actions\Landed;

use App\Models\Shipment;

/** Removes a shipment with its lines and charges (each removal is audited). */
final class DeleteShipmentAction
{
    public function __invoke(Shipment $shipment): void
    {
        $shipment->lines()->get()->each->delete();
        $shipment->charges()->get()->each->delete();
        $shipment->delete();
    }
}
