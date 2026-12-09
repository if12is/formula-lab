<?php

namespace App\Actions\Production;

use App\Models\BatchReport;
use App\Models\ProductionBatch;

/** Appends one signed batch report to the batch's record (F-12). Append-only: nothing is updated, a reissue is a new row. */
final class RecordBatchReportAction
{
    /**
     * @param  array<string, mixed>  $request  The exact request the engine built the report from.
     * @param  array<string, mixed>  $report  The engine's document (with its reportHash).
     */
    public function __invoke(ProductionBatch $batch, array $request, array $report, ?int $userId): BatchReport
    {
        $header = $report['header'];

        return BatchReport::query()->create([
            'tenant_id' => $batch->tenant_id,
            'production_batch_id' => $batch->getKey(),
            'formula_id' => $batch->formulaVersion->formula_id,
            'formula_version_id' => $batch->formula_version_id,
            'report_hash' => $report['reportHash'],
            'input_hash' => $header['inputHash'],
            'output_hash' => $header['outputHash'],
            'engine_version' => $header['engineVersion'],
            'dataset_version' => $header['datasetVersion'],
            'draft' => (bool) $report['draft'],
            'request' => $request,
            'report' => $report,
            'issued_by' => $userId,
            'issued_at' => now(),
        ]);
    }
}
