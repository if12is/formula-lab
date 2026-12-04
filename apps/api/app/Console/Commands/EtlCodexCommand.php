<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsReferenceImportResult;
use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Services\ReferenceData\ManualDatasetImportService;
use App\Support\ReferenceData\CodexTableParser;
use Illuminate\Console\Command;

/** E-02: reads the Codex CXS 210/211 tables (SAP range, density, iodine value, fatty acids) from the extraction template a person fills in from the standard. Never run by the scheduler: the standard is not downloaded. */
class EtlCodexCommand extends Command
{
    use PrintsReferenceImportResult;
    use TracksEtlRun;

    protected $signature = 'etl:codex
        {--file= : The filled-in extraction template (CSV)}
        {--template= : Write the blank extraction template to this path and stop}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compare and report, but keep nothing}';

    protected $description = 'Import Codex CXS 210/211 oil ranges (SAP, density, iodine, fatty acids) from a hand-filled extraction template, with source page and review flag';

    public function handle(ManualDatasetImportService $service): int
    {
        if (is_string($this->option('template')) && $this->option('template') !== '') {
            file_put_contents($this->option('template'), CodexTableParser::templateHeader());
            $this->line(__('reference_data.command.template_written', ['path' => $this->option('template')]));

            return self::SUCCESS;
        }

        return $this->trackEtlRun(EtlJob::Codex, function () use ($service): int {
            try {
                $this->printResult($service->importCodex($this->option('file'), (bool) $this->option('force'), (bool) $this->option('dry-run')));
            } catch (ReferenceDataFormatException $exception) {
                $this->failEtl(__('reference_data.command.failed', ['dataset' => 'Codex', 'reason' => $exception->getMessage()]));
            }

            return $this->etlExitCode();
        });
    }
}
