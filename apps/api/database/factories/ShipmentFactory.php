<?php

namespace Database\Factories;

use App\Models\Shipment;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Shipment> */
class ShipmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'reference' => 'SH-'.fake()->unique()->bothify('####??'),
            'supplier_name' => null,
            'supplier_ref' => null,
            'sanad_purchase_uuid' => null,
            'shipment_date' => '2026-03-10',
            'currency' => 'EGP',
            'fx_mode' => Shipment::FX_TABLE,
            'source_id' => Source::factory(),
            'vat_mode' => null,
            'vat_rate_pct' => null,
            'vat_recoverable' => null,
            'note' => null,
        ];
    }

    /** The invoice is in a foreign currency at a rate typed on the shipment. */
    public function manualRate(string $currency, string $rate, string $rateDate = '2026-03-10'): static
    {
        return $this->state(fn () => [
            'currency' => $currency,
            'fx_mode' => Shipment::FX_MANUAL,
            'fx_rate' => $rate,
            'fx_rate_date' => $rateDate,
            'fx_source_id' => Source::factory(),
            'fx_confidence' => 'L3_standard',
        ]);
    }

    /** Input VAT switched off. */
    public function vatDisabled(): static
    {
        return $this->state(['vat_mode' => 'disabled', 'vat_rate_pct' => null]);
    }

    /** Input VAT at a rate, with the recoverability decided on the shipment. */
    public function vatRate(string $rate, ?bool $recoverable): static
    {
        return $this->state(['vat_mode' => 'rate', 'vat_rate_pct' => $rate, 'vat_recoverable' => $recoverable]);
    }
}
