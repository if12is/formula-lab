<?php

namespace App\Actions\Landed;

use App\Models\ShipmentCharge;

/** Removes a charge from a shipment. */
final class DeleteShipmentChargeAction
{
    public function __invoke(ShipmentCharge $charge): void
    {
        $charge->delete();
    }
}
