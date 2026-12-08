<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsReferenceImportResult;
use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Services\ReferenceData\PubchemImportService;
use Illuminate\Console\Command;

/**
 * E-04: looks the base substances up in PubChem by CAS number (molecular formula, molecular weight, names) and fills only the empty values of our own
 * substances, listing every disagreement in the quality report. Safe to run again (the same answers give the same file hash and change nothing). Not
 * scheduled: the NCBI/NLM policy pages are still to be read (HUMAN-TODO E-04).
 */
class EtlPubchemCommand extends Command
{
    use PrintsReferenceImportResult;
    use TracksEtlRun;

    protected $signature = 'etl:pubchem
        {--cas=* : Add a CAS number to the base list (the substances, usage ranges and starting-point files name the rest)}
        {--file= : Read this snapshot file (a stored raw file of an earlier import) instead of asking PubChem}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compare and report, but keep nothing}';

    protected $description = 'Look the base substances up in PubChem by CAS (formula, molecular weight, names), fill only empty values and list conflicts for review';

    public function handle(PubchemImportService $service): int
    {
        $extra = array_values(array_filter(array_map('trim', (array) $this->option('cas'))));

        return $this->trackEtlRun(EtlJob::Pubchem, function () use ($service, $extra): int {
            try {
                $this->printResult($service->import($extra, $this->option('file'), (bool) $this->option('force'), (bool) $this->option('dry-run')));
            } catch (ReferenceDataFormatException $exception) {
                $this->failEtl(__('reference_data.command.failed', ['dataset' => 'PubChem', 'reason' => $exception->getMessage()]));
            }

            return $this->etlExitCode();
        });
    }
}
