<?php

namespace App\Services\Quality;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Quality\MeasurementKind;
use App\Exceptions\Domain\EngineException;
use App\Http\Filters\ListQuery;
use App\Models\PerformanceMeasurement;
use App\Support\DecimalNormalizer;
use App\Support\Engine\QualityEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * W-03, the timing tab: how long each batch actual-cost calculation took, read from the monotonic clock around the calculation when it ran. The
 * summary (count, shortest, longest, mean, median) is the engine's description of the runs in view; it compares them with nothing.
 */
final class BatchTimingListService
{
    public function __construct(
        private readonly EnsureDefaultTenantAction $ensureDefaultTenant,
        private readonly FamilyOptions $families,
        private readonly QualityEngine $engine,
    ) {}

    /**
     * @return array{list: array<string, mixed>, summary: array<string, mixed>}
     *
     * @throws EngineException
     */
    public function page(Request $request): array
    {
        $builder = ListQuery::for($this->listing(), $request)
            ->search(['batch_number', 'formula_code', 'formula_name'], 'measurements.timing.search_placeholder')
            ->select('family', $this->families->forTenant((string) ($this->ensureDefaultTenant)()->getKey()), column: 'product_type', labelKey: 'measurements.filters.family')
            ->dateRange('measured_at', labelKey: 'measurements.filters.measured_at')
            ->numberRange('duration', column: 'value', labelKey: 'measurements.timing.filters.duration')
            ->sortable(['batch' => 'batch_number', 'formula' => 'formula_code', 'measured_at', 'duration' => 'value'], default: 'measured_at', direction: 'desc', labelPrefix: 'measurements.timing.sorts')
            ->perPage(25, [10, 25, 50, 100]);

        $values = $builder->apply()->pluck('value')->map(fn (mixed $value): string => DecimalNormalizer::normalize((string) $value))->all();
        $described = $values === [] ? null : $this->engine->describe([['values' => $values, 'step' => '0.001']])[0];

        return [
            'list' => $builder->paginate(fn (PerformanceMeasurement $row): array => [
                'id' => $row->getKey(),
                'batch_number' => $row->getAttribute('batch_number'),
                'formula_code' => $row->getAttribute('formula_code'),
                'formula_name' => $row->getAttribute('formula_name'),
                'family' => $row->getAttribute('product_type'),
                'measured_at' => $row->measured_at->toIso8601String(),
                'duration_ms' => $row->value,
                'lines' => $row->context['lines'] ?? null,
                'engine_version' => $row->context['engine_version'] ?? null,
                'source_hash' => $row->source_ref,
                'href' => route('production.batches.show', $row->production_batch_id, false),
            ]),
            'summary' => ['runs' => count($values), 'duration_ms' => $described !== null && $described['ok'] ? $described['value'] : null],
        ];
    }

    /** @return Builder<PerformanceMeasurement> */
    private function listing(): Builder
    {
        $derived = PerformanceMeasurement::query()
            ->select('performance_measurements.*')
            ->selectRaw('production_batches.batch_number, formulas.code as formula_code, formulas.name as formula_name, formulas.product_type')
            ->join('production_batches', 'production_batches.id', '=', 'performance_measurements.production_batch_id')
            ->join('formulas', 'formulas.id', '=', 'performance_measurements.formula_id')
            ->where('performance_measurements.kind', MeasurementKind::BatchCalcMs->value);

        return PerformanceMeasurement::query()->fromSub($derived, 'performance_measurements');
    }
}
