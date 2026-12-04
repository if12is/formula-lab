<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsReferenceImportResult;
use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Services\ReferenceData\FrameFormulationImportService;
use Illuminate\Console\Command;

/**
 * E-03: reads the UK frame formulation pages (product category x ingredient class x maximum concentration) of the product categories our families fall
 * under. Safe to run again (the same pages give the same file hash and change nothing). Not scheduled: the reuse permission is still open (HUMAN-TODO).
 */
class EtlFrameFormulationsCommand extends Command
{
    use PrintsReferenceImportResult;
    use TracksEtlRun;

    protected $signature = 'etl:frame-formulations
        {--category=* : Product category codes to read (the number before the dot, e.g. 1 = Skin care); the configured ones by default}
        {--file= : Read this snapshot file (a stored raw file of an earlier import) instead of the pages}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compare and report, but keep nothing}';

    protected $description = 'Import UK frame formulations (OPSS): product category x ingredient class x maximum concentration, with source page, basis as stated and file hash';

    public function handle(FrameFormulationImportService $service): int
    {
        $categories = array_map('strval', (array) $this->option('category'));

        return $this->trackEtlRun(EtlJob::FrameFormulations, function () use ($service, $categories): int {
            try {
                $this->printResult($service->import($categories, $this->option('file'), (bool) $this->option('force'), (bool) $this->option('dry-run')));
            } catch (ReferenceDataFormatException $exception) {
                $this->failEtl(__('reference_data.command.failed', ['dataset' => 'frame formulations', 'reason' => $exception->getMessage()]));
            }

            return $this->etlExitCode();
        });
    }
}
