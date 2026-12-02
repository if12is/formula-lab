<?php

namespace App\Services\Purchase;

use App\Http\Filters\ListQuery;
use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Models\TradeMaterial;
use App\Support\DecimalNormalizer;
use App\Support\Engine\GapText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * G-06: read side of the material page's "actual purchase prices" tab: the Sanad purchase lines of the linked product (filtered,
 * sorted, paged), and the weighted average of the chosen window with how each line was treated. The window is the purchase-date
 * filter; the other filters only choose which lines are shown, never what the average is made of.
 */
final class PurchasePriceListService
{
    public function __construct(private readonly PurchasePriceService $prices) {}

    /**
     * @return array{summary: array<string, mixed>, list: array<string, mixed>}
     */
    public function present(Request $request, TradeMaterial $material): array
    {
        $from = $this->date($request->query('purchase_date_from'));
        $to = $this->date($request->query('purchase_date_to'));
        $report = $this->prices->reports(collect([$material]), $from, $to)[$material->getKey()];
        $verdicts = collect($report['lines'])->keyBy('lineId');

        return [
            'summary' => $this->summary($material, $report, $from, $to),
            'list' => $this->list($request, $material, $verdicts->all()),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function summary(TradeMaterial $material, array $report, ?string $from, ?string $to): array
    {
        return [
            'linked' => $material->sanad_product_uuid !== null,
            'window' => ['from' => $from, 'to' => $to],
            'ok' => $report['ok'],
            'price' => $report['price'],
            'display_price' => $report['displayPrice'],
            'totals' => $report['totals'],
            'trace' => $report['trace'],
            'missing' => array_map(fn (array $gap): array => GapText::present($gap), $report['missing']),
            'warnings' => $report['warnings'],
            'counts' => [
                'used' => collect($report['lines'])->where('verdict', 'used')->count(),
                'excluded' => collect($report['lines'])->where('verdict', 'excluded')->count(),
                'missing' => collect($report['lines'])->where('verdict', 'missing')->count(),
            ],
            'engine' => ['input_hash' => $report['inputHash'] ?? null, 'output_hash' => $report['outputHash'] ?? null],
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $verdicts  The engine's verdict per line uuid.
     * @return array<string, mixed>
     */
    private function list(Request $request, TradeMaterial $material, array $verdicts): array
    {
        $uuid = $material->sanad_product_uuid;
        $derived = SanadPurchaseLine::query()
            ->select('sanad_purchase_lines.*')
            ->selectRaw('s.name as supplier_name')
            ->leftJoin('sanad_suppliers_cache as s', 's.uuid', '=', 'sanad_purchase_lines.sanad_supplier_uuid')
            ->when($uuid === null, fn (Builder $query) => $query->whereRaw('false'), fn (Builder $query) => $query->where('sanad_purchase_lines.sanad_product_uuid', $uuid))
            ->when($material->tenant_id !== null, fn (Builder $query) => $query->where('sanad_purchase_lines.tenant_id', $material->tenant_id));

        $base = SanadPurchaseLine::query()
            ->when($uuid === null, fn (Builder $query) => $query->whereRaw('false'), fn (Builder $query) => $query->where('sanad_product_uuid', $uuid))
            ->when($material->tenant_id !== null, fn (Builder $query) => $query->where('tenant_id', $material->tenant_id));
        $verdictIds = fn (string $verdict): array => array_keys(array_filter($verdicts, fn (array $line): bool => $line['verdict'] === $verdict));

        return ListQuery::for(SanadPurchaseLine::query()->fromSub($derived, 'sanad_purchase_lines'), $request)
            ->search(['supplier_name', 'invoice_number', 'batch_number'], 'purchase_prices.search_placeholder')
            ->select('supplier', $this->supplierOptions($base), column: 'sanad_supplier_uuid', labelKey: 'purchase_prices.filters.supplier')
            ->select('status', $this->statusOptions($base), column: 'purchase_status', labelKey: 'purchase_prices.filters.status')
            ->select('treatment', [
                ['value' => 'used', 'labelKey' => 'purchase_prices.verdict.used'],
                ['value' => 'excluded', 'labelKey' => 'purchase_prices.verdict.excluded'],
                ['value' => 'missing', 'labelKey' => 'purchase_prices.verdict.missing'],
            ], labelKey: 'purchase_prices.filters.treatment', using: fn (Builder $query, string $value) => $query->whereIn('sanad_uuid', $verdictIds($value)))
            ->dateRange('purchase_date', labelKey: 'purchase_prices.filters.window')
            ->sortable(['date' => 'purchase_date', 'supplier' => 'supplier_name', 'quantity' => 'quantity', 'unit_cost' => 'unit_cost'], default: 'date', direction: 'desc', labelPrefix: 'purchase_prices.sorts')
            ->perPage((int) config('purchasing.list_per_page'), [10, 25, 50, 100])
            ->paginate(fn (SanadPurchaseLine $line): array => $this->row($line, $verdicts[$line->sanad_uuid] ?? null));
    }

    /**
     * @param  array<string, mixed>|null  $verdict
     * @return array<string, mixed>
     */
    private function row(SanadPurchaseLine $line, ?array $verdict): array
    {
        $number = fn (mixed $value): ?string => $value === null ? null : DecimalNormalizer::normalize((string) $value);

        return [
            'id' => $line->sanad_uuid,
            'purchase_uuid' => $line->sanad_purchase_uuid,
            'invoice_number' => $line->invoice_number,
            'purchase_date' => $line->purchase_date->toDateString(),
            'status' => $line->purchase_status,
            'supplier' => $line->getAttribute('supplier_name'),
            'uom' => $line->purchase_uom,
            'quantity' => $number($line->quantity),
            'received_quantity' => $number($line->received_quantity),
            'unit_cost' => $number($line->unit_cost),
            'discount_amount' => $number($line->discount_amount),
            'currency' => $line->currency,
            'batch_number' => $line->batch_number,
            'verdict' => $verdict['verdict'] ?? null,
            'reason' => $verdict['reason'] ?? null,
            'kg' => $verdict['kg'] ?? null,
            'net' => $verdict['net'] ?? null,
            'price_per_kg' => $verdict['pricePerKg'] ?? null,
        ];
    }

    /**
     * @param  Builder<SanadPurchaseLine>  $base
     * @return list<array{value: string, label: string}>
     */
    private function supplierOptions(Builder $base): array
    {
        $uuids = (clone $base)->whereNotNull('sanad_supplier_uuid')->distinct()->pluck('sanad_supplier_uuid')->all();
        $names = SanadSupplier::query()->whereIn('uuid', $uuids)->pluck('name', 'uuid');

        return collect($uuids)->map(fn (string $uuid): array => ['value' => $uuid, 'label' => (string) ($names[$uuid] ?? $uuid)])->sortBy('label')->values()->all();
    }

    /**
     * @param  Builder<SanadPurchaseLine>  $base
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(Builder $base): array
    {
        return (clone $base)->distinct()->orderBy('purchase_status')->pluck('purchase_status')
            ->map(fn (string $status): array => ['value' => $status, 'label' => trans()->has("purchase_prices.status.{$status}") ? __("purchase_prices.status.{$status}") : $status])
            ->values()->all();
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
