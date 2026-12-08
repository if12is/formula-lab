<?php

namespace App\Services\Landed;

use App\Http\Filters\ListQuery;
use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Support\Coa\LotCoaSql;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * S-11, read side of the intake list: the Sanad purchases (the read-only cache of their lines, grouped by purchase) each with the landed cost
 * recorded for it and the state of the certificates of analysis of its lots. The purchase itself lives in Sanad; nothing here edits it.
 * Filtered, sorted and paginated through ListQuery. A line's certificate is matched by LotCoaSql (one rule for the list and for the page): only a person's link counts as confirmed or waiting; a lot match is shown apart as probable.
 */
final class IntakeListService
{
    public function __construct(private readonly IntakeLandedCostService $landed) {}

    /**
     * The whole `list` prop.
     *
     * @return array<string, mixed>
     */
    public function list(Request $request): array
    {
        $statusOptions = SanadPurchaseLine::query()->distinct()->orderBy('purchase_status')->pluck('purchase_status')
            ->map(fn (string $status): array => ['value' => $status, 'label' => trans()->has("purchase_prices.status.{$status}") ? __("purchase_prices.status.{$status}") : $status])->values()->all();

        $page = ListQuery::for(SanadPurchaseLine::query()->withoutGlobalScopes()->fromSub($this->grouped(), 'sanad_purchase_lines'), $request)
            ->search(['supplier_name', 'invoice_number', 'purchase_uuid_text'], 'landed.intake.search_placeholder')
            ->select('status', $statusOptions, column: 'purchase_status', labelKey: 'landed.intake.filters.status')
            ->select('supplier', $this->supplierOptions(), column: 'supplier_uuid', labelKey: 'landed.intake.filters.supplier')
            ->select('landed', [
                ['value' => 'none', 'labelKey' => 'landed.intake.filters.landed_options.none'],
                ['value' => 'recorded', 'labelKey' => 'landed.intake.filters.landed_options.recorded'],
            ], labelKey: 'landed.intake.filters.landed', using: fn (Builder $q, string $value) => $value === 'none' ? $q->where('shipments_count', 0) : $q->where('shipments_count', '>', 0))
            ->select('coa', [
                ['value' => 'complete', 'labelKey' => 'landed.intake.filters.coa_options.complete'],
                ['value' => 'partial', 'labelKey' => 'landed.intake.filters.coa_options.partial'],
                ['value' => 'none', 'labelKey' => 'landed.intake.filters.coa_options.none'],
                ['value' => 'pending', 'labelKey' => 'landed.intake.filters.coa_options.pending'],
                ['value' => 'probable', 'labelKey' => 'landed.intake.filters.coa_options.probable'],
            ], labelKey: 'landed.intake.filters.coa', using: fn (Builder $q, string $value) => match ($value) {
                'complete' => $q->whereColumn('coa_confirmed', 'lines_count'),
                'partial' => $q->where('coa_confirmed', '>', 0)->whereColumn('coa_confirmed', '<', 'lines_count'),
                'none' => $q->where('coa_confirmed', 0),
                'probable' => $q->where('coa_probable', '>', 0),
                default => $q->where('coa_pending', '>', 0),
            })
            ->dateRange('purchase_date', labelKey: 'landed.intake.filters.purchase_date')
            ->sortable(['date' => 'purchase_date', 'supplier' => 'supplier_name', 'invoice' => 'invoice_number', 'lines' => 'lines_count', 'coa' => 'coa_confirmed'], default: 'date', direction: 'desc', labelPrefix: 'landed.intake.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (SanadPurchaseLine $row): array => $this->row($row));

        $landed = $this->landed->forPurchases(array_column($page['rows'], 'purchase_uuid'));
        $page['rows'] = array_map(fn (array $row): array => [
            ...$row,
            'landed_state' => $landed[$row['purchase_uuid']]['state']->value,
            'shipment' => $landed[$row['purchase_uuid']]['shipment'],
        ], $page['rows']);

        return $page;
    }

    /** One row per Sanad purchase: its header, how many lines and how many of them have a confirmed / a waiting certificate that a person linked, and how many only a probable match, and the shipments recorded for it. */
    private function grouped(): Builder
    {
        $lines = SanadPurchaseLine::query()
            ->select('sanad_purchase_lines.*')
            ->selectRaw(LotCoaSql::link('sanad_purchase_lines').' as coa_link')
            ->selectRaw(LotCoaSql::status('sanad_purchase_lines').' as coa_status')
            ->selectRaw('s.name as supplier_name')
            ->leftJoin('sanad_suppliers_cache as s', 's.uuid', '=', 'sanad_purchase_lines.sanad_supplier_uuid');

        // The inner query is tenant-scoped; the outer ones read from it, which carries no tenant column to narrow on.
        return SanadPurchaseLine::query()->withoutGlobalScopes()->fromSub($lines, 'l')
            ->selectRaw('l.sanad_purchase_uuid as sanad_uuid')
            ->selectRaw('l.sanad_purchase_uuid as purchase_uuid')
            ->selectRaw('l.sanad_purchase_uuid::text as purchase_uuid_text')
            ->selectRaw('min(l.invoice_number) as invoice_number')
            ->selectRaw('min(l.purchase_date) as purchase_date')
            ->selectRaw('min(l.purchase_status) as purchase_status')
            ->selectRaw('min(l.sanad_supplier_uuid::text) as supplier_uuid')
            ->selectRaw('min(l.supplier_name) as supplier_name')
            ->selectRaw('count(*) as lines_count')
            ->selectRaw("sum(case when l.coa_link = 'verified' and l.coa_status = 'confirmed' then 1 else 0 end) as coa_confirmed")
            ->selectRaw("sum(case when l.coa_link = 'verified' and l.coa_status = 'extracted' then 1 else 0 end) as coa_pending")
            ->selectRaw("sum(case when l.coa_link = 'probable' and l.coa_status <> 'rejected' then 1 else 0 end) as coa_probable")
            ->selectRaw('(select count(*) from shipments sh where sh.sanad_purchase_uuid = l.sanad_purchase_uuid and (sh.tenant_id is null or sh.tenant_id = l.tenant_id)) as shipments_count')
            ->groupBy('l.sanad_purchase_uuid', 'l.tenant_id');
    }

    /** @return array<string, mixed> */
    private function row(SanadPurchaseLine $row): array
    {
        $uuid = (string) $row->getAttribute('purchase_uuid');
        $status = (string) $row->getAttribute('purchase_status');

        return [
            'purchase_uuid' => $uuid,
            'invoice_number' => $row->getAttribute('invoice_number'),
            'purchase_date' => substr((string) $row->getAttribute('purchase_date'), 0, 10),
            'status' => $status,
            'status_label' => trans()->has("purchase_prices.status.{$status}") ? __("purchase_prices.status.{$status}") : $status,
            'supplier' => $row->getAttribute('supplier_name'),
            'lines_count' => (int) $row->getAttribute('lines_count'),
            'coa_confirmed' => (int) $row->getAttribute('coa_confirmed'),
            'coa_pending' => (int) $row->getAttribute('coa_pending'),
            'coa_probable' => (int) $row->getAttribute('coa_probable'),
            'href' => route('shipments.intake.show', $uuid, false),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function supplierOptions(): array
    {
        $uuids = SanadPurchaseLine::query()->whereNotNull('sanad_supplier_uuid')->distinct()->pluck('sanad_supplier_uuid')->all();
        $names = SanadSupplier::query()->whereIn('uuid', $uuids)->pluck('name', 'uuid');

        return collect($uuids)->map(fn (string $uuid): array => ['value' => $uuid, 'label' => (string) ($names[$uuid] ?? $uuid)])->sortBy('label')->values()->all();
    }
}
