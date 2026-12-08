<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsReferenceImportResult;
use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Services\ReferenceData\SoapOilsImportService;
use Illuminate\Console\Command;

/** E-08: reads the open oil database of soapformulator.com (ODbL, confidence L6) and compares it with the Codex ranges in the quality report. Not scheduled. */
class EtlSoapOilsCommand extends Command
{
    use PrintsReferenceImportResult;
    use TracksEtlRun;

    protected $signature = 'etl:soap-oils
        {--file= : Read this JSON file (a stored raw file of an earlier import) instead of downloading it}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compare and report, but keep nothing}';

    protected $description = 'Import the soapformulator.com open oil database (SAP, iodine value, fatty acids) as an L6 reference and compare it with the Codex ranges';

    public function handle(SoapOilsImportService $service): int
    {
        return $this->trackEtlRun(EtlJob::SoapOils, function () use ($service): int {
            try {
                $this->printResult($service->import($this->option('file'), (bool) $this->option('force'), (bool) $this->option('dry-run')));
            } catch (ReferenceDataFormatException $exception) {
                $this->failEtl(__('reference_data.command.failed', ['dataset' => 'soapformulator.com', 'reason' => $exception->getMessage()]));
            }

            return $this->etlExitCode();
        });
    }
}
