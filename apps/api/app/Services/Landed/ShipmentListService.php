<?php

namespace App\Services\Landed;

use App\Http\Filters\ListQuery;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\TradeMaterial;
use App\Support\Currencies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Read side of the shipments: the filtered, sorted, paginated list and the lookups of its forms. */
final class ShipmentListService
{
    /**
     * The whole `list` prop for /shipments.
     *
     * @return array<string, mixed>
     */
    public function list(Request $request): array
    {
        $yesNo = fn (string $prefix): array => [
            ['value' => '1', 'labelKey' => "{$prefix}.yes"],
            ['value' => '0', 'labelKey' => "{$prefix}.no"],
        ];
        $currencies = array_map(fn (array $option): array => ['value' => $option['value'], 'label' => $option['label']], Currencies::options());

        return ListQuery::for(Shipment::query()->withCount(['lines', 'charges']), $request)
            ->search(['reference', 'supplier_name', 'supplier_ref', 'note'], 'landed.list.search_placeholder')
            ->select('currency', $currencies, labelKey: 'landed.filters.currency')
            ->select('vat', [
                ['value' => 'none', 'labelKey' => 'landed.filters.vat_options.none'],
                ['value' => 'disabled', 'labelKey' => 'landed.filters.vat_options.disabled'],
                ['value' => 'rate', 'labelKey' => 'landed.filters.vat_options.rate'],
            ], labelKey: 'landed.filters.vat', using: fn (Builder $q, string $value) => match ($value) {
                'none' => $q->whereNull('vat_mode'),
                default => $q->where('vat_mode', $value),
            })
            ->select('material', $this->materialOptions(), labelKey: 'landed.filters.material', using: fn (Builder $q, string $value) => $q->whereHas('lines', fn (Builder $lines) => $lines->where('trade_material_id', $value)))
            ->select('sanad_linked', $yesNo('landed.filters.sanad_linked'), labelKey: 'landed.filters.sanad_linked_label', using: fn (Builder $q, string $value) => $value === '1' ? $q->whereNotNull('sanad_purchase_uuid') : $q->whereNull('sanad_purchase_uuid'))
            ->dateRange('shipment_date', labelKey: 'landed.filters.shipment_date')
            ->sortable(['reference', 'supplier_name', 'shipment_date', 'currency', 'lines_count', 'charges_count', 'updated_at'], default: 'shipment_date', direction: 'desc', labelPrefix: 'landed.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (Shipment $shipment): array => [
                'id' => $shipment->getKey(),
                'reference' => $shipment->reference,
                'supplier_name' => $shipment->supplier_name,
                'shipment_date' => $shipment->shipment_date->toDateString(),
                'currency' => $shipment->currency,
                'lines_count' => $shipment->lines_count,
                'charges_count' => $shipment->charges_count,
                'vat_mode' => $shipment->vat_mode?->value,
                'has_sanad_link' => $shipment->sanad_purchase_uuid !== null,
            ]);
    }

    /** @return list<array{value: string, label: string}> The materials that appear on a shipment line: the filter's choices. */
    private function materialOptions(): array
    {
        $ids = ShipmentLine::query()->distinct()->pluck('trade_material_id')->all();

        return TradeMaterial::query()->whereIn('id', $ids)->orderBy('trade_name')->get()
            ->map(fn (TradeMaterial $material): array => ['value' => $material->getKey(), 'label' => $material->trade_name])->all();
    }
}
