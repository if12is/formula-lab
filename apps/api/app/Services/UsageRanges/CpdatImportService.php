<?php

namespace App\Services\UsageRanges;

use App\Actions\ReferenceData\DownloadSourceFileAction;
use App\Actions\ReferenceData\StoreSourceFileAction;
use App\Actions\UsageRanges\ImportUsageRangesAction;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Exceptions\Domain\UsageRangeImportException;
use App\Models\UsageRangeImport;
use App\Support\Clock\Clock;
use App\Support\Engine\EngineRunner;
use App\Support\UsageRanges\CpdatCompositionReader;
use App\Support\UsageRanges\CpdatReadCounts;
use App\Support\UsageRanges\UsageRangeAggregator;
use Illuminate\Support\Facades\DB;

/**
 * E-06: the CPDat usage-range import. Gets the file (downloads it, or takes the one the operator supplies) with the E-01 download and
 * raw-file-storage actions, stops when it is byte-identical to the last import's, reads it, aggregates and writes inside one transaction.
 * A dry run does all of it and keeps nothing.
 */
final class CpdatImportService
{
    public function __construct(
        private DownloadSourceFileAction $download,
        private StoreSourceFileAction $store,
        private CpdatCompositionReader $reader,
        private ImportUsageRangesAction $write,
        private Clock $clock,
        private EngineRunner $engine,
    ) {}

    /**
     * @return array{import: UsageRangeImport, unchanged: bool, dryRun: bool, groups: int}
     *
     * @throws UsageRangeImportException
     */
    public function import(?string $localFile = null, bool $force = false, bool $dryRun = false): array
    {
        $url = (string) config('usage_ranges.source.composition_url');
        $temporary = null;

        if ($localFile === null) {
            $temporary = (string) tempnam(sys_get_temp_dir(), 'cpdat');
            $this->fetch($url, $temporary);
            $path = $temporary;
            $name = 'ChemExpo_bulk_composition_chemicals.zip';
        } else {
            $path = $localFile;
            $url = 'local-file:'.basename($localFile);
            $name = basename($localFile);
        }

        try {
            try {
                $file = $this->store->__invoke((string) config('usage_ranges.storage_dir'), $path, $name, ! $dryRun);
            } catch (ReferenceDataFormatException $exception) {
                throw UsageRangeImportException::notAnArchive($name);
            }

            $last = UsageRangeImport::query()->where('dataset', config('usage_ranges.dataset'))->newestFirst()->first();

            if (! $force && $last !== null && $last->file_sha256 === $file->sha256) {
                return ['import' => $last, 'unchanged' => true, 'dryRun' => $dryRun, 'groups' => 0];
            }

            $counts = new CpdatReadCounts;
            $aggregator = new UsageRangeAggregator($this->engine);

            foreach ($this->reader->read($path, $counts) as $record) {
                $aggregator->add($record);
            }

            if ($counts->used === 0) {
                throw UsageRangeImportException::noRecords($name);
            }

            $groups = $aggregator->groups();

            DB::beginTransaction();

            try {
                $import = ($this->write)($groups, $counts, $file, $url, $localFile === null ? 'ChemExpo bulk composition download of '.$this->clock->now()->toDateString() : 'local copy '.$name);
                $dryRun ? DB::rollBack() : DB::commit();
            } catch (\Throwable $exception) {
                DB::rollBack();

                throw $exception;
            }

            return ['import' => $import, 'unchanged' => false, 'dryRun' => $dryRun, 'groups' => count($groups)];
        } finally {
            if ($temporary !== null && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /** @throws UsageRangeImportException */
    private function fetch(string $url, string $target): void
    {
        $previous = config('reference_data.http.timeout_seconds');
        config(['reference_data.http.timeout_seconds' => (int) config('usage_ranges.download_timeout_seconds')]);

        try {
            $this->download->__invoke($url, $target, (string) config('usage_ranges.source.expected_start'));
        } catch (ReferenceDataFormatException $exception) {
            throw UsageRangeImportException::downloadFailed($url, $exception->getMessage());
        } finally {
            config(['reference_data.http.timeout_seconds' => $previous]);
        }
    }
}
