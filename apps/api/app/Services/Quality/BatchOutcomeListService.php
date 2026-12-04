<?php

namespace App\Services\Quality;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Production\ProductionBatchStatus;
use App\Enums\Quality\MeasurementKind;
use App\Exceptions\Domain\EngineException;
use App\Http\Filters\ListQuery;
use App\Models\ProductionBatch;
use App\Support\DecimalNormalizer;
use App\Support\Engine\QualityEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * W-03, the batches tab: the waste and the yield of every closed batch, as recorded when it closed (the engine's `batchOutcome` over the figures on
 * the batch). A batch where one of them was not recorded shows the reason; nothing is filled in. The summary describes the figures in view.
 */
final class BatchOutcomeListService
{
    public function __construct(
        private readonly EnsureDefaultTenantAction $ensureDefaultTenant,
        private readonly FamilyOptions $families,
        private readonly QualityEngine $engine,
        private readonly MeasurementReasons $reasons,
    ) {}

    /**
     * @return array{list: array<string, mixed>, summary: array<string, mixed>}
     *
     * @throws EngineException
     */
    public function page(Request $request): array
    {
        $builder = ListQuery::for($this->listing(), $request)
            ->search(['batch_number', 'formula_code', 'formula_name'], 'measurements.batches.search_placeholder')
            ->select('family', $this->families->forTenant((string) ($this->ensureDefaultTenant)()->getKey()), column: 'product_type', labelKey: 'measurements.filters.family')
            ->dateRange('production_date', labelKey: 'measurements.batches.filters.production_date')
            ->boolean('has_waste', column: 'has_waste', labelKey: 'measurements.batches.filters.has_waste')
            ->boolean('has_yield', column: 'has_yield', labelKey: 'measurements.batches.filters.has_yield')
            ->sortable(['batch' => 'batch_number', 'formula' => 'formula_code', 'date' => 'production_date', 'waste' => 'waste_pct', 'yield' => 'yield_pct'], default: 'date', direction: 'desc', labelPrefix: 'measurements.batches.sorts')
            ->perPage(25, [10, 25, 50, 100]);

        $all = $builder->apply()->get();
        $list = $builder->paginate(fn (ProductionBatch $batch): array => [
            'id' => $batch->getKey(),
            'batch_number' => $batch->batch_number,
            'formula_code' => $batch->getAttribute('formula_code'),
            'formula_name' => $batch->getAttribute('formula_name'),
            'family' => $batch->getAttribute('product_type'),
            'production_date' => $batch->getAttribute('production_date'),
            'waste_pct' => $this->decimal($batch->getAttribute('waste_pct')),
            'waste_reason' => $this->reasons->text($batch->getAttribute('waste_reason')),
            'yield_pct' => $this->decimal($batch->getAttribute('yield_pct')),
            'yield_reason' => $this->reasons->text($batch->getAttribute('yield_reason')),
            'recorded_at' => $batch->getAttribute('recorded_at'),
            'backfilled' => (bool) $batch->getAttribute('backfilled'),
            'href' => route('production.batches.show', $batch, false),
        ]);

        return ['list' => $list, 'summary' => $this->summary($all)];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, ProductionBatch>  $batches
     * @return array<string, mixed>
     *
     * @throws EngineException
     */
    private function summary($batches): array
    {
        $waste = $batches->pluck('waste_pct')->filter(fn (mixed $value): bool => $value !== null)->map(fn (mixed $value): string => $this->decimal($value))->values()->all();
        $yield = $batches->pluck('yield_pct')->filter(fn (mixed $value): bool => $value !== null)->map(fn (mixed $value): string => $this->decimal($value))->values()->all();
        $described = $this->engine->describe(array_values(array_filter([
            $waste === [] ? null : ['values' => $waste, 'step' => '0.001'],
            $yield === [] ? null : ['values' => $yield, 'step' => '0.001'],
        ])));

        return [
            'batches' => $batches->count(),
            'waste' => $waste === [] ? null : $described[0]['value'] ?? null,
            'yield' => $yield === [] ? null : ($described[$waste === [] ? 0 : 1]['value'] ?? null),
            'waste_missing' => $batches->count() - count($waste),
            'yield_missing' => $batches->count() - count($yield),
        ];
    }

    private function decimal(mixed $value): ?string
    {
        return $value === null ? null : DecimalNormalizer::normalize((string) $value);
    }

    /** @return Builder<ProductionBatch> */
    private function listing(): Builder
    {
        $derived = ProductionBatch::query()
            ->select('production_batches.*')
            ->selectRaw('formulas.code as formula_code, formulas.name as formula_name, formulas.product_type')
            ->selectRaw('production_batches.started_at::date as production_date')
            ->selectRaw('waste.value as waste_pct, waste.reason as waste_reason, yield.value as yield_pct, yield.reason as yield_reason')
            ->selectRaw('coalesce(waste.measured_at, yield.measured_at) as recorded_at')
            ->selectRaw("coalesce((waste.context->>'backfilled')::boolean, false) as backfilled")
            ->selectRaw('(waste.value is not null) as has_waste, (yield.value is not null) as has_yield')
            ->join('formula_versions', 'formula_versions.id', '=', 'production_batches.formula_version_id')
            ->join('formulas', 'formulas.id', '=', 'formula_versions.formula_id')
            ->leftJoin('performance_measurements as waste', fn ($join) => $join->on('waste.production_batch_id', '=', 'production_batches.id')->where('waste.kind', '=', MeasurementKind::BatchWastePct->value))
            ->leftJoin('performance_measurements as yield', fn ($join) => $join->on('yield.production_batch_id', '=', 'production_batches.id')->where('yield.kind', '=', MeasurementKind::BatchYieldPct->value))
            ->where('production_batches.status', ProductionBatchStatus::Completed->value);

        return ProductionBatch::query()->fromSub($derived, 'production_batches');
    }
}
