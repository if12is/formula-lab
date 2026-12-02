<?php

namespace App\Services\Landed;

use App\Enums\Confidence;
use App\Enums\Landed\ChargeMode;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Services\Currency\ExchangeRateLookupService;
use App\Support\Currencies;
use App\Support\DecimalNormalizer;

/**
 * A saved shipment as the engine's ShipmentInput (packages/engine/src/landed): every figure with the source and confidence it was
 * recorded with, dated on the shipment date, plus the dated exchange rate of the shipment day for each foreign currency used (the typed
 * rate of the shipment for its invoice currency, otherwise the exchange_rates lookup). A rate that does not exist is simply not sent:
 * the engine reports it missing. Nothing is converted, allocated or chosen here.
 */
final class ShipmentEngineInput
{
    public function __construct(
        private ExchangeRateLookupService $exchangeRates,
        private ShipmentVatService $vat,
    ) {}

    /** @return array<string, mixed> */
    public function build(Shipment $shipment): array
    {
        $shipment->loadMissing(['lines', 'charges', 'fxSource']);

        return [
            'shipmentId' => (string) $shipment->getKey(),
            'shipmentDate' => $shipment->shipment_date->toDateString(),
            'currency' => $shipment->currency,
            'lines' => $shipment->lines->map(fn (ShipmentLine $line): array => $this->line($shipment, $line))->values()->all(),
            'charges' => $shipment->charges->map(fn (ShipmentCharge $charge): array => $this->charge($shipment, $charge))->values()->all(),
            'fxRates' => $this->fxRates($shipment),
            'vat' => $this->vat->engineInput($shipment),
            'places' => (int) config('landed.allocation_places'),
        ];
    }

    /** @return array<string, mixed> */
    private function line(Shipment $shipment, ShipmentLine $line): array
    {
        $source = (string) ($line->source_id ?? $shipment->source_id);

        return array_filter([
            'lineId' => (string) $line->getKey(),
            'materialId' => (string) $line->trade_material_id,
            'quantity' => $this->sourced($shipment, $line->quantity, $line->unit, $source, $line->confidence),
            'unitPrice' => $this->sourced($shipment, $line->unit_price, $shipment->currency, $source, $line->confidence),
            'volume' => $line->volume === null ? null : $this->sourced($shipment, $line->volume, (string) $line->volume_unit, $source, $line->confidence),
            'packages' => $line->packages === null ? null : $this->sourced($shipment, $line->packages, 'pc', $source, $line->confidence),
            'dutyRatePct' => $line->duty_rate_pct === null ? null : $this->sourced($shipment, $line->duty_rate_pct, '%', (string) $line->duty_source_id, $line->duty_confidence),
        ], fn (mixed $part): bool => $part !== null);
    }

    /** @return array<string, mixed> */
    private function charge(Shipment $shipment, ShipmentCharge $charge): array
    {
        return array_filter([
            'chargeId' => (string) $charge->getKey(),
            'type' => $charge->type->value,
            'basis' => $charge->allocation_basis->value,
            'mode' => $charge->mode->value,
            'amount' => $charge->mode === ChargeMode::Amount && $charge->amount !== null
                ? $this->sourced($shipment, $charge->amount, $charge->currency, (string) ($charge->source_id ?? $shipment->source_id), $charge->confidence)
                : null,
            'vatBase' => $charge->vat_base,
        ], fn (mixed $part): bool => $part !== null);
    }

    /** @return array{value: string, unit: string, sourceId: string, confidence: string, validFrom: string} */
    private function sourced(Shipment $shipment, string $value, string $unit, string $sourceId, ?Confidence $confidence): array
    {
        return [
            'value' => DecimalNormalizer::normalize($value),
            'unit' => $unit,
            'sourceId' => $sourceId,
            'confidence' => (string) $confidence?->value,
            'validFrom' => $shipment->shipment_date->toDateString(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function fxRates(Shipment $shipment): array
    {
        $date = $shipment->shipment_date->toDateString();
        $currencies = collect([$shipment->currency, ...$shipment->charges->where('mode', ChargeMode::Amount)->pluck('currency')->all()])
            ->reject(fn (string $currency): bool => Currencies::isBase($currency))
            ->unique()
            ->values();

        $rates = [];
        foreach ($currencies as $currency) {
            if ($currency === $shipment->currency && $shipment->usesManualRate()) {
                $rates[] = [
                    'from' => $currency,
                    'to' => Currencies::base(),
                    'rate' => DecimalNormalizer::normalize((string) $shipment->fx_rate),
                    'date' => $shipment->fx_rate_date->toDateString(),
                    'sourceId' => (string) $shipment->fx_source_id,
                    'source' => $shipment->fxSource->title,
                    'confidence' => $shipment->fx_confidence?->value,
                ];

                continue;
            }

            $found = $this->exchangeRates->rateOn($currency, $date);
            if ($found !== null) {
                $rates[] = [
                    'from' => $currency,
                    'to' => Currencies::base(),
                    'rate' => DecimalNormalizer::normalize($found['rate']),
                    'date' => $found['rate_date'],
                    'sourceId' => $found['source_id'],
                    'source' => $found['source_title'],
                    'confidence' => $found['confidence'],
                ];
            }
        }

        return $rates;
    }
}
