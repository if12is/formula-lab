<?php

namespace App\Actions\Production;

use App\Models\ProductionBatch;
use App\Models\ProductionBatchCostSnapshot;

/** Appends one engine run of the actual batch cost to the batch's record (Q-06). Append-only: nothing is updated, a re-run is a new row. */
final class RecordBatchCostSnapshotAction
{
    /**
     * @param  array<string, mixed>  $input  The exact engine input.
     * @param  array<string, mixed>  $report  The engine's report.
     * @param  array<string, mixed>  $context  What the screen needs to read the report again (price sources by id, line names, the approval used).
     * @param  array{from: string|null, to: string}  $window
     */
    public function __invoke(ProductionBatch $batch, array $input, array $report, array $context, array $window, ?int $userId): ProductionBatchCostSnapshot
    {
        $totals = $report['totals'] ?? null;
        $variance = $report['variance'] ?? null;

        return ProductionBatchCostSnapshot::query()->create([
            'tenant_id' => $batch->tenant_id,
            'production_batch_id' => $batch->getKey(),
            'formula_id' => $batch->formulaVersion->formula_id,
            'formula_version_id' => $batch->formula_version_id,
            'production_date' => $window['to'],
            'window_from' => $window['from'],
            'window_to' => $window['to'],
            'allow_quote_fallback' => (bool) $report['allowQuoteFallback'],
            'threshold_pct' => $report['thresholdPct'],
            'has_gaps' => ! $report['ok'],
            'total_cost' => $totals['total']['value'] ?? null,
            'per_unit_cost' => $totals['perUnit']['value'] ?? null,
            'calculated_unit_cost' => $report['calculated']['perUnit'] ?? null,
            'variance_amount' => $variance['amount']['value'] ?? null,
            'variance_pct' => $variance['pctDisplay'] ?? null,
            'variance_direction' => $variance['direction'] ?? null,
            'verdict' => $variance['verdict'] ?? null,
            'input' => $input,
            'report' => $report,
            'context' => $context,
            'input_hash' => $report['inputHash'],
            'output_hash' => $report['outputHash'],
            'engine_version' => $report['engineVersion'],
            'computed_by' => $userId,
            'computed_at' => now(),
        ]);
    }
}
