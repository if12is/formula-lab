<?php

namespace App\Services\Production;

use App\Actions\Production\RecordBatchCostSnapshotAction;
use App\Exceptions\Domain\EngineException;
use App\Exceptions\Domain\ProductionException;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchCostSnapshot;
use App\Models\User;
use App\Services\Quality\MeasurementService;
use App\Support\Clock\MonotonicClock;
use App\Support\Engine\GapText;
use App\Support\Engine\ProductionEngine;
use Illuminate\Support\Facades\DB;

/**
 * Q-06: the actual cost of a production batch at actual purchase prices against the calculated cost, by the engine (`batchActualCost`). A batch in
 * progress is costed live (a preview, nothing stored); a CLOSED batch has its runs recorded append-only (RecordBatchCostSnapshotAction), the newest
 * one is what the screens show and a re-run when new purchases arrive is a new row. Nothing is worked out here: the input is shaped by
 * BatchCostInputService, the answer is the engine's, and a gap comes back named (never zero).
 */
final class BatchActualCostService
{
    /** The lang group that names what a gap is about (price, quantity, conversion, units). */
    private const GAP_SUBJECTS = 'production.actual_cost.gap_subjects';

    public function __construct(
        private readonly BatchCostInputService $inputs,
        private readonly ProductionEngine $engine,
        private readonly RecordBatchCostSnapshotAction $record,
        private readonly MonotonicClock $monotonic,
        private readonly MeasurementService $measurements,
    ) {}

    /**
     * One engine run, not stored.
     *
     * @return array{input: array<string, mixed>, report: array<string, mixed>, context: array<string, mixed>, window: array{from: string|null, to: string}}
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function compute(ProductionBatch $batch): array
    {
        $built = $this->inputs->build($batch);
        $answer = $this->engine->run('batch-actual-cost', $built['input']);
        if (! $answer['ok'] || ! isset($answer['value'])) {
            throw EngineException::invalidInput('batch-actual-cost');
        }

        return [
            'input' => $built['input'],
            'report' => $answer['value'],
            'context' => [
                'sources' => $built['sources'],
                'names' => $built['names'],
                'approval' => $built['approval'] === null ? null : ['id' => $built['approval']->getKey(), 'unit_cost' => $built['approval']->unit_cost, 'approved_at' => $built['approval']->approved_at->toIso8601String()],
            ],
            'window' => $this->inputs->window($batch),
        ];
    }

    /**
     * Records a run on a closed batch. When the newest run on record was made on exactly the same input, it is returned and nothing is appended.
     * W-03: how long the calculation took (the engine call and the inputs it reads) is measured with the monotonic clock around it and recorded
     * with the run, whether or not the run added a new row.
     *
     * @throws ProductionException When the batch is still open: its figures can still change.
     * @throws EngineException When the engine cannot answer.
     */
    public function record(ProductionBatch $batch, ?User $user): ProductionBatchCostSnapshot
    {
        if ($batch->isOpen()) {
            throw ProductionException::costBatchNotClosed($batch->batch_number);
        }

        $startedNs = $this->monotonic->nanoseconds();
        $run = $this->compute($batch);
        $finishedNs = $this->monotonic->nanoseconds();

        return DB::transaction(function () use ($batch, $run, $user, $startedNs, $finishedNs): ProductionBatchCostSnapshot {
            // Two people pressing the button at once must not append the same run twice.
            ProductionBatch::query()->whereKey($batch->getKey())->lockForUpdate()->first();
            $latest = $this->latest($batch);
            $snapshot = $latest !== null && $latest->input_hash === $run['report']['inputHash']
                ? $latest
                : ($this->record)($batch, $run['input'], $run['report'], $run['context'], $run['window'], $user?->getKey());
            $this->measurements->recordBatchCalcTime($batch, $snapshot, $startedNs, $finishedNs, $user);

            return $snapshot;
        });
    }

    public function latest(ProductionBatch $batch): ?ProductionBatchCostSnapshot
    {
        return ProductionBatchCostSnapshot::query()->where('production_batch_id', $batch->getKey())->orderByDesc('computed_at')->orderByDesc('id')->first();
    }

    /**
     * The batch page's "actual cost" section.
     *
     * @return array<string, mixed>
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function forPage(ProductionBatch $batch): array
    {
        $urls = ['record' => route('production.batches.actual-cost.store', $batch, false)];
        $settings = $this->settings();

        if ($batch->isOpen()) {
            $run = $this->compute($batch);

            return $this->present('live', $run['report'], $run['context'], $run['window'], null, [], $urls, $settings);
        }

        $snapshot = $this->latest($batch);
        if ($snapshot === null) {
            return ['mode' => 'not_recorded', 'settings' => $settings, 'urls' => $urls, 'history' => []];
        }
        $history = ProductionBatchCostSnapshot::query()->where('production_batch_id', $batch->getKey())->orderByDesc('computed_at')->orderByDesc('id')->with('computer')
            ->get(['id', 'computed_at', 'computed_by', 'has_gaps', 'per_unit_cost', 'variance_amount', 'variance_pct', 'variance_direction', 'input_hash', 'output_hash']);
        $window = ['from' => $snapshot->window_from?->toDateString(), 'to' => $snapshot->window_to->toDateString()];

        return $this->present('recorded', $snapshot->report, $snapshot->context, $window, $snapshot, $history->all(), $urls, [
            ...$settings,
            'allow_quote_fallback' => $snapshot->allow_quote_fallback,
            'threshold_pct' => $snapshot->threshold_pct,
        ]);
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $context
     * @param  array{from: string|null, to: string}  $window
     * @param  list<ProductionBatchCostSnapshot>  $history
     * @param  array<string, string>  $urls
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function present(string $mode, array $report, array $context, array $window, ?ProductionBatchCostSnapshot $snapshot, array $history, array $urls, array $settings): array
    {
        return [
            'mode' => $mode,
            'report' => $report,
            'gaps' => GapText::all(array_values($report['missing']), $context['names'], self::GAP_SUBJECTS),
            'sources' => $context['sources'],
            'entities' => array_map(fn (string $name): array => ['label' => $name], $context['names']),
            'approval' => $context['approval'],
            'window' => $window,
            'settings' => $settings,
            'recorded' => $snapshot === null ? null : ['id' => $snapshot->getKey(), 'at' => $snapshot->computed_at->toIso8601String(), 'by' => $snapshot->computer?->name],
            'history' => array_map(fn (ProductionBatchCostSnapshot $row): array => [
                'id' => $row->getKey(),
                'at' => $row->computed_at->toIso8601String(),
                'by' => $row->computer?->name,
                'complete' => ! $row->has_gaps,
                'per_unit' => $row->per_unit_cost,
                'variance_amount' => $row->variance_amount,
                'variance_pct' => $row->variance_pct,
                'direction' => $row->variance_direction?->value,
                'input_hash' => $row->input_hash,
                'output_hash' => $row->output_hash,
            ], $history),
            'urls' => $urls,
        ];
    }

    /** @return array{lookback_days: int|null, allow_quote_fallback: bool, threshold_pct: string|null} */
    private function settings(): array
    {
        return [
            'lookback_days' => config('production.cost_lookback_days'),
            'allow_quote_fallback' => (bool) config('production.allow_quote_fallback'),
            'threshold_pct' => config('production.cost_variance_threshold_pct'),
        ];
    }
}
