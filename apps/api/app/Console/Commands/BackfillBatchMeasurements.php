<?php

namespace App\Console\Commands;

use App\Enums\Production\ProductionBatchStatus;
use App\Models\ProductionBatch;
use App\Services\Quality\MeasurementService;
use Illuminate\Console\Command;

/**
 * W-03: records the waste and the yield of batches that were closed before the measurements existed. The figures come from the closed batch
 * itself (it can no longer change), the row says it was backfilled, and its time is the time of this run, not of the closing.
 */
class BackfillBatchMeasurements extends Command
{
    protected $signature = 'measurements:backfill-batches';

    protected $description = 'Record the waste and the yield of closed batches that have none yet';

    public function handle(MeasurementService $measurements): int
    {
        $done = 0;
        ProductionBatch::query()->where('status', ProductionBatchStatus::Completed)->orderBy('started_at')->each(function (ProductionBatch $batch) use ($measurements, &$done): void {
            $measurements->recordBatchOutcome($batch, null, backfilled: true);
            $done++;
        });
        $this->info(__('measurements.backfill_done', ['count' => $done]));

        return self::SUCCESS;
    }
}
