<?php

namespace App\Actions\Landed;

use App\Models\ShipmentLine;

/** Changes a shipment line: material, quantity, invoice price, allocation figures, duty rate and sources. */
final class UpdateShipmentLineAction
{
    /** @param  array<string, mixed>  $data */
    public function __invoke(ShipmentLine $line, array $data): ShipmentLine
    {
        $line->update($data);

        return $line;
    }
}
