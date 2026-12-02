<?php

namespace Database\Factories;

use App\Enums\Confidence;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\TradeMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShipmentLine> */
class ShipmentLineFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'shipment_id' => Shipment::factory(),
            'trade_material_id' => TradeMaterial::factory(),
            'quantity' => '100',
            'unit' => 'kg',
            'unit_price' => '10',
            'volume' => null,
            'volume_unit' => null,
            'packages' => null,
            'duty_rate_pct' => null,
            'duty_source_id' => null,
            'duty_confidence' => null,
            'source_id' => null,
            'confidence' => Confidence::L2SupplierTds,
            'position' => 0,
        ];
    }
}
