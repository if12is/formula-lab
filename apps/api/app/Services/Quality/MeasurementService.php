<?php

namespace App\Services\Quality;

use App\Actions\Quality\RecordMeasurementAction;
use App\Enums\Landed\PriceBasis;
use App\Enums\Production\BatchLineKind;
use App\Enums\Quality\MeasurementKind;
use App\Enums\Quality\MeasurementSource;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\PerformanceMeasurement;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchCostSnapshot;
use App\Models\User;
use App\Services\Costing\CostReportEngineService;
use App\Support\DecimalNormalizer;
use App\Support\Engine\QualityEngine;

/**
 * The single write path of the measurements (W-03). It records what happened when it happened and never works a number out: the cost per kg of a
 * version is the engine's cost report, the waste and yield of a batch are the engine's `batchOutcome` over the figures recorded on the batch, and a
 * duration is the difference of two readings of the injected monotonic clock, taken by the caller around the calculation. A figure that could not
 * be measured is recorded with its reason, never as a zero. No benchmark and no target is kept.
 */
final class MeasurementService
{
    public function __construct(
        private readonly RecordMeasurementAction $record,
        private readonly CostReportEngineService $costReports,
        private readonly QualityEngine $engine,
    ) {}

    /**
     * The cost per kg of the version the optimizer started from and of the version it made, both from the engine's cost report on the same price
     * basis. With no earlier version there is nothing to compare: the "before" is recorded with that reason.
     *
     * @param  array<string, mixed>  $answer  The optimizer's answer the version was made from (its own cost per kg is kept as context).
     */
    public function recordOptimizerComparison(Formula $formula, ?FormulaVersion $baseline, FormulaVersion $version, array $answer, ?User $user, PriceBasis $basis = PriceBasis::Quote): void
    {
        $subject = ['formula_id' => $formula->getKey(), 'formula_version_id' => $version->getKey()];
        $before = $baseline === null ? null : $this->costReports->run($baseline, $basis)['report'];
        $after = $this->costReports->run($version, $basis)['report'];
        $optimizer = ['optimizer_cost_per_kg' => $answer['costPerKg'] ?? null, 'optimizer_input_hash' => $answer['inputHash'] ?? null, 'engine_version' => $after['engineVersion']];

        ($this->record)((string) $formula->tenant_id, MeasurementKind::OptimizerCostBefore, $subject, $this->total($before), $before === null ? 'measurements.no_baseline_version' : $this->firstReason($before), MeasurementSource::CostReport, $before['outputHash'] ?? null, [
            'basis' => $basis->value,
            'baseline_version_id' => $baseline?->getKey(),
            'baseline_version' => $baseline?->version,
            'input_hash' => $before['inputHash'] ?? null,
            'engine_version' => $after['engineVersion'],
        ], $user?->getKey());
        ($this->record)((string) $formula->tenant_id, MeasurementKind::OptimizerCostAfter, $subject, $this->total($after), $this->firstReason($after), MeasurementSource::CostReport, $after['outputHash'], [
            'basis' => $basis->value,
            'version' => $version->version,
            'input_hash' => $after['inputHash'],
            ...$optimizer,
        ], $user?->getKey());
    }

    /**
     * The waste and the yield of a closed batch, from the figures recorded on it: the weights of its raw-material lines, the waste, the units the
     * order planned and the units made. Each is recorded once per batch (a second call changes nothing); one that was not recorded is kept with why.
     */
    public function recordBatchOutcome(ProductionBatch $batch, ?User $user, bool $backfilled = false): void
    {
        $existing = PerformanceMeasurement::query()->where('production_batch_id', $batch->getKey())->whereIn('kind', [MeasurementKind::BatchWastePct, MeasurementKind::BatchYieldPct])->pluck('kind')->map(fn (MeasurementKind $kind): string => $kind->value)->all();
        if (count($existing) === 2) {
            return;
        }
        $batch->loadMissing(['lines', 'order', 'formulaVersion']);
        $answer = $this->engine->batchOutcome([
            'weighedLinesG' => $batch->lines->where('kind', BatchLineKind::RawMaterial)->map(fn ($line): ?string => $line->actual_quantity === null ? null : DecimalNormalizer::normalize($line->actual_quantity))->values()->all(),
            'actualWasteG' => $batch->actual_waste_g === null ? null : DecimalNormalizer::normalize($batch->actual_waste_g),
            'plannedUnits' => $batch->order->units_count === null ? null : DecimalNormalizer::normalize($batch->order->units_count),
            'actualUnits' => $batch->actual_units === null ? null : DecimalNormalizer::normalize($batch->actual_units),
        ]);
        $gaps = collect($answer['ok'] ? ($answer['value']['gaps'] ?? []) : ($answer['missing'] ?? []));
        $reasonOf = fn (array $properties): ?string => $gaps->first(fn (array $gap): bool => in_array($gap['property'], $properties, true))['reason'] ?? null;
        $subject = ['formula_id' => $batch->formulaVersion->formula_id, 'formula_version_id' => $batch->formula_version_id, 'production_batch_id' => $batch->getKey()];
        $context = ['batch_number' => $batch->batch_number, 'backfilled' => $backfilled];
        $value = $answer['ok'] ? $answer['value'] : [];

        foreach ([
            [MeasurementKind::BatchWastePct, $value['wastePct'] ?? null, $reasonOf(['actualWasteG', 'weighedLinesG'])],
            [MeasurementKind::BatchYieldPct, $value['yieldPct'] ?? null, $reasonOf(['plannedUnits', 'actualUnits', 'units'])],
        ] as [$kind, $figure, $reason]) {
            if (! in_array($kind->value, $existing, true)) {
                ($this->record)((string) $batch->tenant_id, $kind, $subject, $figure, $reason ?? 'measurements.nothing_recorded', MeasurementSource::BatchRecord, $batch->formula_hash, $context, $user?->getKey());
            }
        }
    }

    /**
     * How long a batch actual-cost calculation took, from two readings of the monotonic clock taken around the engine call (in nanoseconds). The
     * millisecond figure is the whole-number reading cut to three decimals by integer arithmetic only, so no float is involved.
     */
    public function recordBatchCalcTime(ProductionBatch $batch, ProductionBatchCostSnapshot $snapshot, int $startedNs, int $finishedNs, ?User $user): void
    {
        $microseconds = intdiv(max(0, $finishedNs - $startedNs), 1000);
        ($this->record)((string) $batch->tenant_id, MeasurementKind::BatchCalcMs, ['formula_id' => $snapshot->formula_id, 'formula_version_id' => $snapshot->formula_version_id, 'production_batch_id' => $batch->getKey()], sprintf('%d.%03d', intdiv($microseconds, 1000), $microseconds % 1000), null, MeasurementSource::MonotonicClock, $snapshot->output_hash, [
            'batch_number' => $batch->batch_number,
            'snapshot_id' => $snapshot->getKey(),
            'input_hash' => $snapshot->input_hash,
            'engine_version' => $snapshot->engine_version,
            'lines' => count($snapshot->report['lines'] ?? []),
        ], $user?->getKey());
    }

    /** @param  array<string, mixed>|null  $report */
    private function total(?array $report): ?string
    {
        return $report === null || ! $report['ok'] || $report['total'] === null ? null : DecimalNormalizer::normalize($report['total']['value']);
    }

    /** @param  array<string, mixed>|null  $report */
    private function firstReason(?array $report): ?string
    {
        return $report === null || $report['ok'] ? null : (string) ($report['missing'][0]['reason'] ?? 'cost.price_missing');
    }
}
