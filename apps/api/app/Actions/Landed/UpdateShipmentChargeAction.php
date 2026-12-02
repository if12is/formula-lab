<?php

namespace App\Actions\Landed;

use App\Models\ShipmentCharge;

/** Changes a shipment charge: type, amount and currency, allocation basis, VAT flag and source. */
final class UpdateShipmentChargeAction
{
    /** @param  array<string, mixed>  $data */
    public function __invoke(ShipmentCharge $charge, array $data): ShipmentCharge
    {
        $charge->update($data);

        return $charge;
    }
}
