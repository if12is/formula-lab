<?php

namespace App\Services\Landed;

use App\Enums\TaxMode;
use App\Models\Shipment;
use App\Models\TaxRegime;
use App\Services\Tax\TaxRegimeService;
use App\Support\DecimalNormalizer;

/**
 * The input VAT of a shipment as the engine reads it (G-08): the choice made on the shipment (off, or a rate), the dated regimes of the
 * configured tax, whether the VAT is recoverable and whether the regime in force is still `pending` verification. Nothing is defaulted:
 * no choice, no regime in force or an undecided recoverability reach the engine as absent, and the engine names the gap. The only
 * default is config('tax.input_vat.default_recoverable'), which ships as null (undecided).
 */
final class ShipmentVatService
{
    public function __construct(private TaxRegimeService $taxRegimes) {}

    /** @return array<string, mixed> */
    public function engineInput(Shipment $shipment): array
    {
        $setting = match ($shipment->vat_mode) {
            TaxMode::Disabled => ['mode' => 'disabled'],
            TaxMode::Rate => ['mode' => 'rate', 'ratePct' => (string) $this->taxRegimesRate($shipment)],
            null => null,
        };
        $recoverable = $shipment->vat_recoverable ?? config('tax.input_vat.default_recoverable');

        return array_filter([
            'setting' => $setting,
            'regimes' => $this->taxRegimes->engineRegimes((string) $shipment->getKey()),
            'productFamilyId' => (string) $shipment->getKey(),
            'taxType' => config('tax.type'),
            'recoverable' => $recoverable === null ? null : (bool) $recoverable,
            'regimeVerification' => $this->verification($shipment),
        ], fn (mixed $part): bool => $part !== null);
    }

    /** `pending` or `verified` for the regime of the chosen rate in force on the shipment date; null when none is in force. */
    public function verification(Shipment $shipment): ?string
    {
        if ($shipment->vat_mode !== TaxMode::Rate) {
            return null;
        }

        $date = $shipment->shipment_date->toDateString();

        return TaxRegime::query()
            ->where('tax_type', config('tax.type'))
            ->whereNull('product_family_id')
            ->where('rate_pct', $this->taxRegimesRate($shipment))
            ->whereDate('valid_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date))
            ->orderByDesc('valid_from')
            ->value('verification');
    }

    private function taxRegimesRate(Shipment $shipment): string
    {
        return DecimalNormalizer::normalize((string) $shipment->vat_rate_pct);
    }
}
