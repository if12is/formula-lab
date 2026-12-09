<?php

namespace App\Services\Production;

use App\Models\DatasetVersion;
use App\Models\FormulaLine;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchCheck;
use App\Services\Costing\CostReportEngineService;
use App\Support\DecimalNormalizer;

/**
 * F-12: shapes the engine's request for the signed report of a closed batch (nothing is computed here). The formula is the approved version
 * the batch was made from; its material prices are the stored quotes the cost report uses (same quotes, same dated exchange rates, picked by
 * the engine's own rule); the batch is the order's net size with the batch's planned wastage; the density is the one measured on this batch
 * (the latest `density` check). A value the batch does not have is left out or sent empty so the ENGINE names the gap, never a default.
 */
final class BatchReportInputService
{
    /** The batch-check units the engine accepts as a density. */
    private const DENSITY_UNITS = ['g/mL', 'kg/L'];

    public function __construct(private readonly CostReportEngineService $quotes) {}

    /**
     * @return array{request: array<string, mixed>, names: array<string, string>}
     */
    public function build(ProductionBatch $batch, bool $allowDraft): array
    {
        $batch->loadMissing(['order', 'formulaVersion.formula', 'formulaVersion.lines.tradeMaterial']);
        $version = $batch->formulaVersion;
        $lines = $version->lines->all();
        $inputs = $this->quotes->quoteInputs($lines);
        $density = $this->density($batch);

        $request = [
            'datasetVersion' => DatasetVersion::query()->latest('created_at')->value('id') ?? config('formula.unpublished_dataset_version'),
            'lines' => collect($lines)->map(fn (FormulaLine $line): array => array_filter([
                'materialId' => $line->trade_material_id,
                'percentWW' => $line->percent_ww === null ? null : DecimalNormalizer::normalize($line->percent_ww),
                'qs' => $line->is_qs ?: null,
            ], fn (mixed $part): bool => $part !== null))->values()->all(),
            'quotes' => (object) $inputs['candidates'],
            'fxRates' => $inputs['fxRates'],
            'batch' => [
                'size' => ['value' => DecimalNormalizer::normalize($batch->order->batch_size), 'unit' => $batch->order->batch_unit],
                'wastagePct' => $batch->planned_waste_pct === null ? '' : DecimalNormalizer::normalize($batch->planned_waste_pct),
            ],
            'meta' => [
                'formulaCode' => $version->formula->code,
                'formulaVersion' => (string) $version->version,
                'formulaVersionHash' => (string) $version->hash,
                'batchRef' => $batch->batch_number,
            ],
            'allowDraft' => $allowDraft,
        ];
        if ($density !== null) {
            $request['productDensity'] = $density;
        }

        return ['request' => $request, 'names' => collect($inputs['materials'])->map(fn ($material): string => $material->trade_name)->all()];
    }

    /** @return array<string, string>|null The newest density reading of the batch as a sourced value. */
    private function density(ProductionBatch $batch): ?array
    {
        $check = ProductionBatchCheck::query()
            ->where('production_batch_id', $batch->getKey())
            ->where('property', 'density')
            ->whereIn('unit', self::DENSITY_UNITS)
            ->orderByDesc('measured_at')->orderByDesc('id')
            ->first();

        return $check === null ? null : [
            'value' => DecimalNormalizer::normalize($check->value),
            'unit' => $check->unit,
            'sourceId' => 'batch-check:'.$check->getKey(),
            'confidence' => 'L1_coa_batch',
            'validFrom' => $check->measured_at->toDateString(),
        ];
    }
}
