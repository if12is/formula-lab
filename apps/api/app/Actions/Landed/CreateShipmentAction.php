<?php

namespace App\Actions\Landed;

use App\Models\Shipment;

/** Creates the header of a shipment (no lines or charges yet). */
final class CreateShipmentAction
{
    /** @param  array<string, mixed>  $data */
    public function __invoke(array $data): Shipment
    {
        return Shipment::query()->create($data);
    }
}
