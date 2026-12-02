<?php

namespace App\Actions\Landed;

use App\Models\ShipmentLine;

/** Removes a line from a shipment. */
final class DeleteShipmentLineAction
{
    public function __invoke(ShipmentLine $line): void
    {
        $line->delete();
    }
}
