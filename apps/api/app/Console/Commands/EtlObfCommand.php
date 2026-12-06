<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsReferenceImportResult;
use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Services\ReferenceData\ObfImportService;
use Illuminate\Console\Command;

/** E-09: reads the Open Beauty Facts products sold in Egypt (with the order of their ingredients) from the bulk dump. A separate market-analysis dataset, never a compliance source. Not scheduled. */
class EtlObfCommand extends Command
{
    use PrintsReferenceImportResult;
    use TracksEtlRun;

    protected $signature = 'etl:obf
        {--file= : Read this JSON Lines dump (plain or .gz) instead of downloading it}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compare and report, but keep nothing}';

    protected $description = 'Import Open Beauty Facts products sold in Egypt with their ingredient order, as a separate market-analysis dataset';

    public function handle(ObfImportService $service): int
    {
        return $this->trackEtlRun(EtlJob::Obf, function () use ($service): int {
            try {
                $this->printResult($service->import($this->option('file'), (bool) $this->option('force'), (bool) $this->option('dry-run')));
            } catch (ReferenceDataFormatException $exception) {
                $this->failEtl(__('reference_data.command.failed', ['dataset' => 'Open Beauty Facts', 'reason' => $exception->getMessage()]));
            }

            return $this->etlExitCode();
        });
    }
}
