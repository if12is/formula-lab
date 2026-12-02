<?php

namespace App\Actions\Landed;

use App\Models\Shipment;

/** Changes the header of a shipment: supplier text, document, date, currency, exchange rate source and the input VAT choice. */
final class UpdateShipmentAction
{
    /** @param  array<string, mixed>  $data */
    public function __invoke(Shipment $shipment, array $data): Shipment
    {
        $shipment->update($data);

        return $shipment;
    }
}
