<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsReferenceImportResult;
use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Enums\ReferenceData\CosingAnnex;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Services\ReferenceData\CosingImportService;
use Illuminate\Console\Command;

/** E-01: reads CosIng Annexes II to VI from the Commission's CSV export. Safe to run again any time (a byte-identical file changes nothing); built for a weekly schedule (V-03). */
class EtlCosingCommand extends Command
{
    use PrintsReferenceImportResult;
    use TracksEtlRun;

    protected $signature = 'etl:cosing
        {--annex=* : Only these annexes (II, III, IV, V, VI); all five by default}
        {--file= : Read this CSV file instead of downloading (one annex only)}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compare and report, but keep nothing}
        {--scheduled : Marks the run as started by the scheduler (the run history says so)}';

    protected $description = 'Import CosingAnnex II to VI (cosmetic regulation annexes) with source, version, file hash and report';

    public function handle(CosingImportService $service): int
    {
        $requested = array_map('strtoupper', (array) $this->option('annex'));
        $annexes = $requested === [] ? CosingAnnex::cases() : array_map(fn (string $value): ?CosingAnnex => CosingAnnex::tryFrom($value), $requested);

        if (in_array(null, $annexes, true)) {
            $this->error(__('reference_data.command.unknown_annex', ['allowed' => implode(', ', CosingAnnex::values())]));

            return self::FAILURE;
        }

        if ($this->option('file') !== null && count($annexes) !== 1) {
            $this->error(__('reference_data.command.file_needs_one_annex'));

            return self::FAILURE;
        }

        return $this->trackEtlRun(EtlJob::Cosing, function () use ($annexes, $service): int {
            foreach ($annexes as $annex) {
                try {
                    $this->printResult($service->import($annex, $this->option('file'), (bool) $this->option('force'), (bool) $this->option('dry-run')));
                } catch (ReferenceDataFormatException $exception) {
                    $this->failEtl(__('reference_data.command.failed', ['dataset' => $annex->label(), 'reason' => $exception->getMessage()]));
                }
            }

            return $this->etlExitCode();
        });
    }
}
