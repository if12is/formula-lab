<?php

namespace App\Console\Commands;

use App\Actions\ReferenceData\ExportIfraCategoriesAction;
use App\Console\Commands\Concerns\PrintsReferenceImportResult;
use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Services\ReferenceData\IfraImportService;
use Illuminate\Console\Command;

/** E-07 / E-13: reads the IFRA standards overview (limits per category) and the guidance's category tables. Safe to run again any time. */
class EtlIfraCommand extends Command
{
    use PrintsReferenceImportResult;
    use TracksEtlRun;

    protected $signature = 'etl:ifra
        {--only= : standards (limits per category) or categories (the category tables); both by default}
        {--overview= : Read this standards overview .xlsx instead of downloading}
        {--guidance= : Read this guidance .pdf instead of downloading}
        {--export-json= : After importing, write the categories data file to this path (the engine data file is packages/engine/data/ifra-categories.json)}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compare and report, but keep nothing}';

    protected $description = 'Import IFRA standards (limits by product category) and the IFRA product categories with source, version, file hash and report';

    public function handle(IfraImportService $service, ExportIfraCategoriesAction $export): int
    {
        $only = $this->option('only');

        if ($only !== null && ! in_array($only, ['standards', 'categories'], true)) {
            $this->error(__('reference_data.command.unknown_only'));

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');
        $steps = [
            'standards' => fn () => $service->importStandards($this->option('overview'), $force, $dryRun),
            'categories' => fn () => $service->importCategories($this->option('guidance'), $force, $dryRun),
        ];

        return $this->trackEtlRun(EtlJob::Ifra, function () use ($steps, $only, $dryRun, $export): int {
            foreach ($steps as $name => $step) {
                if ($only !== null && $only !== $name) {
                    continue;
                }

                try {
                    $this->printResult($step());
                } catch (ReferenceDataFormatException $exception) {
                    $this->failEtl(__('reference_data.command.failed', ['dataset' => __("reference_data.command.step_{$name}"), 'reason' => $exception->getMessage()]));
                }
            }

            if (! $dryRun && is_string($this->option('export-json')) && $this->option('export-json') !== '') {
                $this->line(__('reference_data.command.exported', ['count' => $export($this->option('export-json')), 'path' => $this->option('export-json')]));
            }

            return $this->etlExitCode();
        });
    }
}
