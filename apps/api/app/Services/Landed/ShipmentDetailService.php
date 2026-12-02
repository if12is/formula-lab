<?php

namespace App\Services\Landed;

use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Enums\TaxMode;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\TradeMaterial;
use App\Services\Tax\TaxRegimeService;
use App\Support\DecimalNormalizer;

/** What the shipment editor shows: the header, its lines and charges as typed (a figure not recorded stays null), and the lookups of the forms. */
final class ShipmentDetailService
{
    public function __construct(private TaxRegimeService $taxRegimes) {}

    /** @return array<string, mixed> */
    public function shipment(Shipment $shipment): array
    {
        $shipment->loadMissing(['source', 'fxSource']);
        $setting = match ($shipment->vat_mode) {
            TaxMode::Disabled => TaxMode::Disabled->value,
            TaxMode::Rate => TaxRegimeService::RATE_PREFIX.DecimalNormalizer::normalize((string) $shipment->vat_rate_pct),
            null => '',
        };

        return [
            'id' => $shipment->getKey(),
            'reference' => $shipment->reference,
            'supplier_name' => $shipment->supplier_name,
            'supplier_ref' => $shipment->supplier_ref,
            'sanad_purchase_uuid' => $shipment->sanad_purchase_uuid,
            'shipment_date' => $shipment->shipment_date->toDateString(),
            'currency' => $shipment->currency,
            'fx_mode' => $shipment->fx_mode,
            'fx_rate' => $shipment->fx_rate === null ? null : DecimalNormalizer::normalize($shipment->fx_rate),
            'fx_rate_date' => $shipment->fx_rate_date?->toDateString(),
            'fx_source_id' => $shipment->fx_source_id,
            'fx_source_title' => $shipment->fxSource?->title,
            'fx_confidence' => $shipment->fx_confidence?->value,
            'source_id' => $shipment->source_id,
            'source_title' => $shipment->source->title,
            'vat_setting' => $setting,
            'vat_recoverable' => $shipment->vat_recoverable,
            'note' => $shipment->note,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function lines(Shipment $shipment): array
    {
        $number = fn (?string $value): ?string => $value === null ? null : DecimalNormalizer::normalize($value);

        return $shipment->lines()->with(['tradeMaterial', 'source', 'dutySource'])->get()
            ->map(fn (ShipmentLine $line): array => [
                'id' => $line->getKey(),
                'trade_material_id' => $line->trade_material_id,
                'name' => $line->tradeMaterial->trade_name,
                'quantity' => $number($line->quantity),
                'unit' => $line->unit,
                'unit_price' => $number($line->unit_price),
                'volume' => $number($line->volume),
                'volume_unit' => $line->volume_unit,
                'packages' => $number($line->packages),
                'duty_rate_pct' => $number($line->duty_rate_pct),
                'duty_source_id' => $line->duty_source_id,
                'duty_source_title' => $line->dutySource?->title,
                'duty_confidence' => $line->duty_confidence?->value,
                'source_id' => $line->source_id,
                'source_title' => $line->source?->title,
                'confidence' => $line->confidence->value,
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    public function charges(Shipment $shipment): array
    {
        return $shipment->charges()->with('source')->get()
            ->map(fn (ShipmentCharge $charge): array => [
                'id' => $charge->getKey(),
                'type' => $charge->type->value,
                'mode' => $charge->mode->value,
                'amount' => $charge->amount === null ? null : DecimalNormalizer::normalize($charge->amount),
                'currency' => $charge->currency,
                'allocation_basis' => $charge->allocation_basis->value,
                'vat_base' => $charge->vat_base,
                'source_id' => $charge->source_id,
                'source_title' => $charge->source?->title,
                'confidence' => $charge->confidence->value,
                'note' => $charge->note,
            ])
            ->all();
    }

    /** @return list<array{value: string, label: string, description: string|null}> Every ingredient a line can be of. */
    public function materialOptions(): array
    {
        return TradeMaterial::query()->ingredients()->with('substance')->orderBy('trade_name')->get()
            ->map(fn (TradeMaterial $material): array => [
                'value' => $material->getKey(),
                'label' => $material->trade_name,
                'description' => collect([$material->grade, $material->substance?->inci])->filter()->implode(' · ') ?: null,
            ])
            ->all();
    }

    /** @return array<string, mixed> Everything the forms of the editor read from the server, in one place. */
    public function lookups(): array
    {
        return [
            'chargeTypeOptions' => ChargeType::options(),
            'basisOptions' => AllocationBasis::options(),
            'vatOptions' => $this->taxRegimes->settingOptions(),
            'chargeDefaults' => $this->chargeDefaults(),
            'unitOptions' => array_map(fn (string $unit): array => ['value' => $unit, 'label' => $unit], ['kg', 'g', 'mg']),
            'volumeUnitOptions' => array_map(fn (string $unit): array => ['value' => $unit, 'label' => $unit], ['L', 'mL']),
        ];
    }

    /** @return array<string, array{basis: string, vat_base: bool}> The configured starting point of each charge type (config/landed.php). */
    public function chargeDefaults(): array
    {
        return collect(config('landed.charge_defaults'))->map(fn (array $row): array => ['basis' => (string) $row['basis'], 'vat_base' => (bool) $row['vat_base']])->all();
    }
}
