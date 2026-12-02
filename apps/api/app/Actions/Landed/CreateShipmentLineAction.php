<?php

namespace App\Actions\Landed;

use App\Models\Shipment;
use App\Models\ShipmentLine;

/** Adds a material to a shipment, after its last line. */
final class CreateShipmentLineAction
{
    /** @param  array<string, mixed>  $data */
    public function __invoke(Shipment $shipment, array $data): ShipmentLine
    {
        $position = $shipment->lines()->max('position');

        return $shipment->lines()->create([...$data, 'position' => $position === null ? 0 : (int) $position + 1]);
    }
}
