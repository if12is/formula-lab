<?php

namespace App\Services\Costing;

use App\Enums\Landed\PriceBasis;
use App\Enums\SourceKind;
use App\Models\DatasetVersion;
use App\Models\FormulaLine;
use App\Models\FormulaVersion;
use App\Models\TradeMaterial;
use App\Services\Landed\DeliveredCostService;
use App\Services\Material\MaterialOptionService;
use App\Services\Purchase\PurchasePriceService;
use App\Support\DecimalNormalizer;
use App\Support\Engine\EngineRunner;
use Illuminate\Support\Collection;

/**
 * The bridge between a formula version and the engine's cost report (the same `calculate` the formula editor shows). It only
 * shapes inputs: the version's lines, and each material's price quotes as engine candidates with the dated exchange rate of their
 * quote day. Nothing is costed in PHP. The quotes are kept in the order they were sent, so an index in the answer names one.
 */
final class CostReportEngineService
{
    public function __construct(
        private readonly EngineRunner $engine,
        private readonly MaterialOptionService $materialOptions,
        private readonly DeliveredCostService $deliveredCosts,
        private readonly PurchasePriceService $purchasePrices,
    ) {}

    /**
     * @return array{
     *     report: array<string, mixed>,
     *     materials: array<string, TradeMaterial>,
     *     quotes: array<string, list<array<string, mixed>>>
     * }
     */
    public function run(FormulaVersion $version, PriceBasis $basis = PriceBasis::Quote, ?string $from = null, ?string $to = null): array
    {
        $version->loadMissing('lines.tradeMaterial.substance');

        return $this->forLines($version->lines->all(), $basis, $from, $to);
    }

    /**
     * The same report for lines that are not (yet) a saved version, such as a what-if the assistant asks about.
     *
     * The materials are costed with their stored price quotes unless the caller asks for the delivered cost (G-07): then each material's quotes
     * are the delivered unit costs of the shipments that carry it, and a material with none is a gap, never a fallback to its quote.
     *
     * @param  list<FormulaLine>  $lines  Lines with their trade material loaded.
     * @return array{
     *     report: array<string, mixed>,
     *     materials: array<string, TradeMaterial>,
     *     quotes: array<string, list<array<string, mixed>>>
     * }
     */
    public function forLines(array $lines, PriceBasis $basis = PriceBasis::Quote, ?string $from = null, ?string $to = null): array
    {
        $lines = collect($lines);
        $materials = $lines->mapWithKeys(fn (FormulaLine $line): array => [$line->trade_material_id => $line->tradeMaterial])->all();
        $options = $this->materialOptions->forMaterials(collect($materials));
        if ($basis === PriceBasis::Delivered) {
            $delivered = $this->deliveredCosts->quotesFor(array_map('strval', array_keys($materials)));
            foreach ($options as $materialId => $option) {
                $options[$materialId]['prices'] = $delivered[$materialId] ?? [];
            }
        }

        if ($basis === PriceBasis::Purchases) {
            $purchased = $this->purchaseQuotes(collect($materials), $from, $to);
            foreach ($options as $materialId => $option) {
                $options[$materialId]['prices'] = $purchased[$materialId] ?? [];
            }
        }

        $quotes = [];
        $candidates = [];
        $fxRates = [];
        foreach ($options as $materialId => $option) {
            $quotes[$materialId] = $option['prices'];
            $candidates[$materialId] = array_map(fn (array $price): array => [
                'value' => $price['amount'],
                'unit' => $price['currency'],
                'sourceId' => $price['source_id'],
                'confidence' => $price['confidence'],
                'validFrom' => $price['quoted_on'],
            ], $option['prices']);

            foreach ($option['prices'] as $price) {
                if ($price['fx'] !== null) {
                    // A rate chosen for one quote day applies to that day's price only (engine FxRate.forDate).
                    $fxRates[] = [
                        'from' => $price['currency'],
                        'to' => 'EGP',
                        'rate' => $price['fx']['rate'],
                        'date' => $price['fx']['rate_date'],
                        'sourceId' => $price['fx']['source_id'],
                        'source' => $price['fx']['source_title'],
                        'confidence' => $price['fx']['confidence'],
                        'forDate' => $price['quoted_on'],
                    ];
                }
            }
        }

        $report = $this->engine->run('cost-report', [
            'datasetVersion' => DatasetVersion::query()->latest('created_at')->value('id') ?? config('formula.unpublished_dataset_version'),
            'lines' => $lines->map(fn (FormulaLine $line): array => array_filter([
                'materialId' => $line->trade_material_id,
                'percentWW' => $line->percent_ww === null ? null : DecimalNormalizer::normalize($line->percent_ww),
                'qs' => $line->is_qs ?: null,
            ], fn (mixed $part): bool => $part !== null))->values()->all(),
            'quotes' => (object) $candidates,
            'fxRates' => $fxRates,
        ]);

        return ['report' => $report, 'materials' => $materials, 'quotes' => $quotes];
    }

    /**
     * G-06: each material's actual weighted-average purchase price (the engine's report) as one synthetic quote. A material whose price
     * is missing (no purchases, a unit without a declared conversion, not linked) gets no quote, so the report names the gap and never
     * falls back to a stored quote.
     *
     * @param  Collection<int|string, TradeMaterial>  $materials
     * @return array<string, list<array<string, mixed>>>
     */
    private function purchaseQuotes(Collection $materials, ?string $from, ?string $to): array
    {
        $quotes = [];
        foreach ($this->purchasePrices->reports($materials, $from, $to) as $materialId => $report) {
            $price = $report['price'] ?? null;
            if (($report['ok'] ?? false) !== true || $price === null) {
                continue;
            }
            $source = $this->purchasePrices->source($materials->get($materialId)?->tenant_id);
            $quotes[(string) $materialId][] = [
                'id' => 'purchase:'.$materialId,
                'amount' => DecimalNormalizer::normalize($price['value']),
                'currency' => 'EGP',
                'per_unit' => 'kg',
                'quoted_on' => $price['validFrom'],
                'source_id' => $price['sourceId'],
                'source_title' => SourceKind::SanadPurchases->label().' · '.$source->title,
                'confidence' => $price['confidence'],
                'fx' => null,
                'basis' => PriceBasis::Purchases->value,
            ];
        }

        return $quotes;
    }
}
