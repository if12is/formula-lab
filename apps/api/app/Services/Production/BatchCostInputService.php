<?php

namespace App\Services\Production;

use App\Enums\Production\BatchLineKind;
use App\Models\FormulaCostApproval;
use App\Models\FormulaLine;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchLine;
use App\Models\TradeMaterial;
use App\Services\Costing\CostReportEngineService;
use App\Services\Landed\DeliveredCostService;
use App\Services\Purchase\PurchasePriceService;
use App\Support\DecimalNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Q-06: the engine's input for the actual cost of a batch. It only SHAPES what each price source offers per line and leaves the choice among
 * them to the engine (`batchActualCost`): the delivered cost of a complete shipment dated on or before the batch (G-07), the weighted-average purchase
 * price over the look-back window ending at the batch date (G-06), the unit cost the batch recorded for the line (packaging), and the stored quote
 * (looked up only when the owner enabled the fallback and only for a raw material, whose quotes are per kg). Nothing is priced, averaged or
 * converted in PHP. The calculated side of each line is the price the approved cost was built on when the batch started.
 */
final class BatchCostInputService
{
    public function __construct(
        private readonly DeliveredCostService $deliveredCosts,
        private readonly PurchasePriceService $purchasePrices,
        private readonly CostReportEngineService $quotes,
    ) {}

    /** The date the batch was made on: the day it started. */
    public function productionDate(ProductionBatch $batch): Carbon
    {
        return $batch->started_at->copy()->startOfDay();
    }

    /** @return array{from: string|null, to: string} The inclusive purchase window ending at the batch date. */
    public function window(ProductionBatch $batch): array
    {
        $to = $this->productionDate($batch);
        $days = config('production.cost_lookback_days');

        return ['from' => $days === null ? null : $to->copy()->subDays((int) $days)->toDateString(), 'to' => $to->toDateString()];
    }

    /**
     * The approved cost in force when the batch started (its own formula version), the calculated side of the comparison.
     */
    public function approval(ProductionBatch $batch): ?FormulaCostApproval
    {
        return FormulaCostApproval::query()
            ->where('formula_version_id', $batch->formula_version_id)
            ->where('approved_at', '<=', $batch->started_at)
            ->orderByDesc('approved_at')->orderByDesc('id')
            ->first();
    }

    /**
     * @return array{input: array<string, mixed>, sources: array<string, array{title: string|null, href: string|null}>, names: array<string, string>}
     */
    public function build(ProductionBatch $batch): array
    {
        $batch->loadMissing(['lines.tradeMaterial', 'formulaVersion.formula']);
        $window = $this->window($batch);
        $date = $window['to'];
        $allowQuote = (bool) config('production.allow_quote_fallback');
        $approval = $this->approval($batch);

        $materialLines = $batch->lines->where('kind', BatchLineKind::RawMaterial);
        $materials = $materialLines->map(fn (ProductionBatchLine $line): TradeMaterial => $line->tradeMaterial)->unique(fn (TradeMaterial $material): string => (string) $material->getKey())->values();

        $delivered = $this->delivered($materials->map(fn (TradeMaterial $material): string => (string) $material->getKey())->all(), $date);
        $purchases = $this->purchases($materials, $window);

        $sources = [];
        $names = [];
        $lines = [];
        foreach ($batch->lines as $line) {
            $id = (string) $line->line_no;
            $label = $line->line_no.' · '.$line->tradeMaterial->trade_name;
            $names[$id] = $label;
            $isMaterial = $line->kind === BatchLineKind::RawMaterial;
            $materialId = (string) $line->trade_material_id;
            $prices = [];
            $absent = [];

            if ($isMaterial) {
                [$prices['delivered'], $absent['delivered']] = $delivered[$materialId];
                [$prices['purchases'], $absent['purchases']] = $purchases[$materialId];
                if ($allowQuote && $prices['delivered'] === null && $prices['purchases'] === null) {
                    [$prices['quote'], $absent['quote']] = $this->quote($line);
                }
            } else {
                [$prices['recorded'], $absent['recorded']] = $this->recorded($line);
                $absent['quote'] = 'production.batch_quote_not_for_packaging';
            }

            foreach ($prices as $candidate) {
                if ($candidate !== null) {
                    $sources[$candidate['sourceId']] ??= $this->sourceEntry($candidate);
                }
            }

            $lines[] = [
                'id' => $id,
                'label' => $label,
                'kind' => $isMaterial ? 'material' : 'packaging',
                'actual' => $line->actual_quantity === null ? null : DecimalNormalizer::normalize($line->actual_quantity),
                'planned' => DecimalNormalizer::normalize($line->planned_quantity),
                'qtyUnit' => $isMaterial ? 'g' : 'pc',
                'costUnit' => $isMaterial ? 'kg' : 'pc',
                'prices' => (object) array_map(fn (?array $candidate): ?array => $candidate === null ? null : array_filter($candidate, fn (mixed $value, string $key): bool => ! in_array($key, ['title', 'href'], true) && $value !== null, ARRAY_FILTER_USE_BOTH), array_filter($prices, fn (?array $candidate): bool => $candidate !== null)),
                'absent' => (object) array_filter($absent, fn (?string $reason): bool => $reason !== null),
                'calculatedUnitCost' => $isMaterial ? $this->calculatedPrice($approval, $materialId) : null,
            ];
        }

        if ($approval !== null) {
            $sources['approved-cost'] = ['title' => __('production.actual_cost.sources.approved_cost'), 'href' => null];
        }

        return [
            'input' => array_filter([
                'lines' => $lines,
                'allowQuoteFallback' => $allowQuote,
                'conversion' => $batch->actual_conversion_egp === null ? null : DecimalNormalizer::normalize($batch->actual_conversion_egp),
                'units' => $batch->actual_units === null ? null : DecimalNormalizer::normalize($batch->actual_units),
                'calculatedUnitCost' => $approval === null ? null : DecimalNormalizer::normalize($approval->unit_cost),
                'thresholdPct' => config('production.cost_variance_threshold_pct'),
            ], fn (mixed $value, string $key): bool => $value !== null || $key === 'conversion' || $key === 'units', ARRAY_FILTER_USE_BOTH),
            'sources' => $sources,
            'names' => $names,
            'approval' => $approval,
        ];
    }

    /**
     * The newest delivered cost on or before the batch date, per raw material: [candidate|null, absent reason|null].
     *
     * @param  list<string>  $materialIds
     * @return array<string, array{0: array<string, mixed>|null, 1: string|null}>
     */
    private function delivered(array $materialIds, string $date): array
    {
        $quotes = $this->deliveredCosts->quotesFor($materialIds);
        $result = [];
        foreach ($materialIds as $materialId) {
            $offers = $quotes[$materialId] ?? [];
            $before = collect($offers)->filter(fn (array $offer): bool => $offer['quoted_on'] <= $date)->sortByDesc('quoted_on')->values();
            $chosen = $before->first();
            $result[$materialId] = $chosen === null
                ? [null, $offers === [] ? 'production.batch_delivered_none' : 'production.batch_delivered_after_batch']
                : [[
                    'value' => DecimalNormalizer::normalize($chosen['amount']),
                    'sourceId' => (string) $chosen['source_id'],
                    'confidence' => $chosen['confidence'],
                    'date' => $chosen['quoted_on'],
                    'ref' => $chosen['shipment']['reference'],
                    'title' => $chosen['source_title'],
                    'href' => route('shipments.show', $chosen['shipment']['id'], false),
                ], null];
        }

        return $result;
    }

    /**
     * The G-06 weighted average per raw material: [candidate|null, absent reason|null].
     *
     * @param  Collection<int, TradeMaterial>  $materials
     * @param  array{from: string|null, to: string}  $window
     * @return array<string, array{0: array<string, mixed>|null, 1: string|null}>
     */
    private function purchases($materials, array $window): array
    {
        $reports = $materials->isEmpty() ? [] : $this->purchasePrices->reports($materials->keyBy(fn (TradeMaterial $material): string => (string) $material->getKey()), $window['from'], $window['to']);
        $result = [];
        foreach ($materials as $material) {
            $materialId = (string) $material->getKey();
            $report = $reports[$materialId] ?? null;
            $price = $report['price'] ?? null;
            if ($report === null || ($report['ok'] ?? false) !== true || $price === null) {
                $result[$materialId] = [null, $report['missing'][0]['reason'] ?? 'purchase.no_purchases'];

                continue;
            }
            $source = $this->purchasePrices->source($material->tenant_id);
            $result[$materialId] = [[
                'value' => DecimalNormalizer::normalize($price['value']),
                'sourceId' => (string) $price['sourceId'],
                'confidence' => $price['confidence'],
                'date' => $price['validFrom'],
                'ref' => ($window['from'] ?? '…').' → '.$window['to'].' · '.$report['totals']['linesUsed'],
                'title' => $source->title,
                'href' => route('materials.show', ['material' => $materialId, 'tab' => 'purchase_prices'], false),
            ], null];
        }

        return $result;
    }

    /**
     * The stored price quote of a raw material, chosen by the engine's cost report exactly as it chooses for a formula (one line at 100 %).
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function quote(ProductionBatchLine $line): array
    {
        $formulaLine = new FormulaLine(['trade_material_id' => $line->trade_material_id, 'percent_ww' => '100']);
        $formulaLine->setRelation('tradeMaterial', $line->tradeMaterial);
        $run = $this->quotes->forLines([$formulaLine]);
        $row = $run['report']['lines'][0] ?? null;
        $quote = $row === null || $row['quoteIndex'] === null ? null : ($run['quotes'][(string) $line->trade_material_id][$row['quoteIndex']] ?? null);
        if ($quote === null || $row['priceEgpPerKg'] === null) {
            return [null, $run['report']['missing'][0]['reason'] ?? 'cost.price_missing'];
        }

        return [[
            'value' => DecimalNormalizer::normalize($row['priceEgpPerKg']),
            'sourceId' => (string) $quote['source_id'],
            'confidence' => $quote['confidence'],
            'date' => $quote['quoted_on'],
            'title' => $quote['source_title'],
            'href' => route('materials.show', ['material' => (string) $line->trade_material_id, 'tab' => 'prices'], false),
        ], null];
    }

    /**
     * The unit cost the batch itself recorded for a packaging line (typed, or the Sanad purchase line of the lot).
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function recorded(ProductionBatchLine $line): array
    {
        if ($line->unit_cost === null || $line->cost_uom !== 'pc') {
            return [null, 'production.batch_recorded_none'];
        }

        return [[
            'value' => DecimalNormalizer::normalize($line->unit_cost),
            'sourceId' => 'batch-line:'.$line->getKey(),
            'ref' => (string) $line->unit_cost_source,
            'title' => __('production.actual_cost.sources.batch_line', ['source' => __('production.batches.cost_source.'.($line->unit_cost_source ?? 'manual'))]),
            'href' => null,
        ], null];
    }

    private function calculatedPrice(?FormulaCostApproval $approval, string $materialId): ?string
    {
        $price = $approval?->material_prices[$materialId]['egp_per_kg'] ?? null;

        return $price === null ? null : DecimalNormalizer::normalize((string) $price);
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return array{title: string|null, href: string|null}
     */
    private function sourceEntry(array $candidate): array
    {
        return ['title' => $candidate['title'] ?? null, 'href' => $candidate['href'] ?? null];
    }
}
