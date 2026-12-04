<?php

namespace App\Services\Quality;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\ProductTier;
use App\Enums\Quality\MeasurementKind;
use App\Exceptions\Domain\EngineException;
use App\Http\Filters\ListQuery;
use App\Models\PerformanceMeasurement;
use App\Support\DecimalNormalizer;
use App\Support\Engine\QualityEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * W-03, the optimizer tab: for every optimizer-made draft, the cost per kg of the version it started from and of the draft (both recorded when
 * the draft was saved, from the engine's cost report) and the difference, which is the engine's. A draft whose "before" could not be measured
 * shows the reason, never a comparison against zero. The summary describes the percentage changes of the drafts in view; it states no target.
 */
final class OptimizerMeasurementListService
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
            ->search(['formula_code', 'formula_name'], 'measurements.optimizer.search_placeholder')
            ->select('family', $this->families->forTenant((string) ($this->ensureDefaultTenant)()->getKey()), column: 'product_type', labelKey: 'measurements.filters.family')
            ->select('tier', ProductTier::class, labelKey: 'measurements.optimizer.filters.tier')
            ->dateRange('measured_at', labelKey: 'measurements.filters.measured_at')
            ->boolean('comparable', column: 'comparable', labelKey: 'measurements.optimizer.filters.comparable')
            ->sortable(['formula' => 'formula_code', 'measured_at', 'tier', 'before' => 'before_cost', 'after' => 'after_cost'], default: 'measured_at', direction: 'desc', labelPrefix: 'measurements.optimizer.sorts')
            ->perPage(25, [10, 25, 50, 100]);

        // The comparison of every draft in view (not only of the page) is one engine call; the page shows its slice of it.
        $all = $builder->apply()->get();
        $comparisons = $this->engine->costComparisons($all->map(fn (PerformanceMeasurement $row): array => ['before' => $this->decimal($row->getAttribute('before_cost')), 'after' => $this->decimal($row->getAttribute('after_cost'))])->all());
        $byId = [];
        foreach ($all as $index => $row) {
            $byId[$row->getKey()] = $comparisons[$index];
        }

        $list = $builder->paginate(function (PerformanceMeasurement $row) use ($byId): array {
            $comparison = $byId[$row->getKey()];

            return [
                'id' => $row->getKey(),
                'formula_code' => $row->getAttribute('formula_code'),
                'formula_name' => $row->getAttribute('formula_name'),
                'family' => $row->getAttribute('product_type'),
                'version' => $row->getAttribute('version_number'),
                'tier' => $row->getAttribute('tier'),
                'measured_at' => $row->measured_at->toIso8601String(),
                'before_cost_per_kg' => $this->decimal($row->getAttribute('before_cost')),
                'before_reason' => $this->reasons->text($row->getAttribute('before_reason')),
                'after_cost_per_kg' => $this->decimal($row->getAttribute('after_cost')),
                'after_reason' => $this->reasons->text($row->reason),
                'delta_cost_per_kg' => $comparison['ok'] ? $comparison['value']['delta'] : null,
                'delta_pct' => $comparison['ok'] ? $comparison['value']['deltaPct'] : null,
                'direction' => $comparison['ok'] ? $comparison['value']['direction'] : null,
                'before_hash' => $row->getAttribute('before_hash'),
                'after_hash' => $row->source_ref,
                'href' => route('formulas.cost-report', $row->formula_id, false),
            ];
        });

        return ['list' => $list, 'summary' => $this->summary($comparisons)];
    }

    /**
     * @param  list<array{ok: bool, value?: array<string, mixed>}>  $comparisons
     * @return array<string, mixed>
     *
     * @throws EngineException
     */
    private function summary(array $comparisons): array
    {
        $measured = array_values(array_filter($comparisons, fn (array $comparison): bool => $comparison['ok']));
        $count = fn (string $direction): int => count(array_filter($measured, fn (array $comparison): bool => $comparison['value']['direction'] === $direction));
        $described = $measured === [] ? null : $this->engine->describe([['values' => array_map(fn (array $comparison): string => $comparison['value']['deltaPct'], $measured), 'step' => '0.001']])[0];

        return [
            'drafts' => count($comparisons),
            'compared' => count($measured),
            'not_comparable' => count($comparisons) - count($measured),
            'lower' => $count('lower'),
            'same' => $count('same'),
            'higher' => $count('higher'),
            'delta_pct' => $described !== null && $described['ok'] ? $described['value'] : null,
        ];
    }

    /** @return Builder<PerformanceMeasurement> */
    private function listing(): Builder
    {
        $derived = PerformanceMeasurement::query()
            ->select('performance_measurements.*')
            ->selectRaw('formulas.code as formula_code, formulas.name as formula_name, formulas.product_type, formula_versions.version as version_number')
            ->selectRaw('performance_measurements.value as after_cost')
            ->selectRaw('before.value as before_cost, before.reason as before_reason, before.source_ref as before_hash')
            ->selectRaw('provenance.tier as tier')
            ->selectRaw('(before.value is not null and performance_measurements.value is not null) as comparable')
            ->join('formulas', 'formulas.id', '=', 'performance_measurements.formula_id')
            ->join('formula_versions', 'formula_versions.id', '=', 'performance_measurements.formula_version_id')
            ->leftJoin('performance_measurements as before', fn ($join) => $join->on('before.formula_version_id', '=', 'performance_measurements.formula_version_id')->where('before.kind', '=', MeasurementKind::OptimizerCostBefore->value))
            ->leftJoin('formula_version_provenances as provenance', 'provenance.formula_version_id', '=', 'performance_measurements.formula_version_id')
            ->where('performance_measurements.kind', MeasurementKind::OptimizerCostAfter->value);

        return PerformanceMeasurement::query()->fromSub($derived, 'performance_measurements');
    }

    private function decimal(mixed $value): ?string
    {
        return $value === null ? null : DecimalNormalizer::normalize((string) $value);
    }
}
