<?php

namespace Database\Factories;

use App\Enums\Confidence;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeMode;
use App\Enums\Landed\ChargeType;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShipmentCharge> */
class ShipmentChargeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'shipment_id' => Shipment::factory(),
            'type' => ChargeType::Freight,
            'mode' => ChargeMode::Amount,
            'amount' => '100',
            'currency' => 'EGP',
            'allocation_basis' => AllocationBasis::Weight,
            'vat_base' => false,
            'source_id' => null,
            'confidence' => Confidence::L2SupplierTds,
            'note' => null,
            'position' => 0,
        ];
    }
}
