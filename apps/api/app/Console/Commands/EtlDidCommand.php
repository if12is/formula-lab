<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsReferenceImportResult;
use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Services\ReferenceData\ManualDatasetImportService;
use App\Support\ReferenceData\DidTableParser;
use Illuminate\Console\Command;

/** E-05: reads the DID list 2023 Part A (detergent ingredients: toxicity and degradation) from the extraction template a person fills in from the list. Never run by the scheduler. */
class EtlDidCommand extends Command
{
    use PrintsReferenceImportResult;
    use TracksEtlRun;

    protected $signature = 'etl:did
        {--file= : The filled-in extraction template (CSV)}
        {--template= : Write the blank extraction template to this path and stop}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compare and report, but keep nothing}';

    protected $description = 'Import DID list 2023 Part A entries from a hand-filled extraction template, with source page and review flag';

    public function handle(ManualDatasetImportService $service): int
    {
        if (is_string($this->option('template')) && $this->option('template') !== '') {
            file_put_contents($this->option('template'), implode(',', DidTableParser::COLUMNS)."\n");
            $this->line(__('reference_data.command.template_written', ['path' => $this->option('template')]));

            return self::SUCCESS;
        }

        return $this->trackEtlRun(EtlJob::Did, function () use ($service): int {
            try {
                $this->printResult($service->importDid($this->option('file'), (bool) $this->option('force'), (bool) $this->option('dry-run')));
            } catch (ReferenceDataFormatException $exception) {
                $this->failEtl(__('reference_data.command.failed', ['dataset' => 'DID', 'reason' => $exception->getMessage()]));
            }

            return $this->etlExitCode();
        });
    }
}
