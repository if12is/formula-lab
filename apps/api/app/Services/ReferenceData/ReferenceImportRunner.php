<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\BuildImportQualityAction;
use App\Actions\ReferenceData\DownloadSourceFileAction;
use App\Actions\ReferenceData\StoreSourceFileAction;
use App\Actions\ReferenceData\WriteImportReportAction;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Models\ReferenceImport;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\DTOs\StoredSourceFile;
use Illuminate\Support\Facades\DB;

/**
 * The one way every reference import runs: get the file (download it, or take the one the operator supplies), hash it, stop when it is
 * byte-identical to the last import's, parse it, write inside one transaction, write the report. A dry run does all of it and keeps nothing.
 */
final class ReferenceImportRunner
{
    public function __construct(
        private DownloadSourceFileAction $download,
        private StoreSourceFileAction $store,
        private WriteImportReportAction $report,
        private BuildImportQualityAction $quality,
    ) {}

    /**
     * @param  string  $expectedStart  A regular expression the downloaded bytes must start with (so an error page is never imported).
     * @param  callable(string, StoredSourceFile, string): callable(): ReferenceImport  $prepare  Receives the file path, the stored file and the source
     *                                                                                            address; parses (may throw) and returns the writer.
     *
     * @throws ReferenceDataFormatException
     */
    public function run(ReferenceDataset $dataset, string $url, string $name, string $expectedStart, ?string $localFile, bool $force, bool $dryRun, callable $prepare): ReferenceImportResult
    {
        $temporary = null;

        if ($localFile === null) {
            $temporary = (string) tempnam(sys_get_temp_dir(), 'refdata');
            $this->download->__invoke($url, $temporary, $expectedStart);
            $path = $temporary;
        } else {
            $path = $localFile;
            $url = 'local-file:'.basename($localFile);
            $name = basename($localFile);
        }

        try {
            $file = $this->store->__invoke($dataset->value, $path, $name, ! $dryRun);
            $last = ReferenceImport::query()->where('dataset', $dataset)->latest('created_at')->first();

            if (! $force && $last !== null && $last->file_sha256 === $file->sha256) {
                return new ReferenceImportResult($dataset, $last, true, $dryRun, null, $file->sha256);
            }

            $write = $prepare($path, $file, $url);

            DB::beginTransaction();

            try {
                $import = $write();
                $import->forceFill(['quality' => $this->quality->__invoke($import)])->save();
                $reportPath = $dryRun ? null : $this->report->__invoke($import);
                $dryRun ? DB::rollBack() : DB::commit();
            } catch (\Throwable $exception) {
                DB::rollBack();

                throw $exception;
            }

            return new ReferenceImportResult($dataset, $import, false, $dryRun, $reportPath, $file->sha256);
        } finally {
            if ($temporary !== null && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
