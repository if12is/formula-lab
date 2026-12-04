<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\FetchFrameFormulationSnapshotAction;
use App\Actions\ReferenceData\ImportKeyedRowsAction;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Models\FrameFormulationLimit;
use App\Support\Clock\Clock;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\FrameFormulationParser;

/**
 * E-03: the UK frame formulation import through the same runner as every other reference import (raw-file hash, idempotency, one transaction, report,
 * quality report). The raw file is the snapshot of the pages read (FrameFormulationSnapshot), so the same pages always give the same hash.
 */
final class FrameFormulationImportService
{
    public function __construct(
        private ReferenceImportRunner $runner,
        private FetchFrameFormulationSnapshotAction $fetch,
        private FrameFormulationParser $parser,
        private ImportKeyedRowsAction $import,
        private Clock $clock,
    ) {}

    /**
     * @param  list<string>|null  $categories  Category codes to read; the configured ones when null.
     *
     * @throws ReferenceDataFormatException
     */
    public function import(?array $categories = null, ?string $file = null, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        $categories = $categories === null || $categories === [] ? array_map('strval', (array) config('reference_data.frame_formulations.categories')) : $categories;
        $indexUrl = rtrim((string) config('reference_data.frame_formulations.base_url'), '/').(string) config('reference_data.frame_formulations.index_path');

        return $this->runner->run(ReferenceDataset::FrameFormulations, $indexUrl, 'frame-formulations-snapshot.html', '/./', $file, $force, $dryRun,
            function (string $path, StoredSourceFile $stored, string $sourceUrl) {
                $parsed = $this->parser->parse((string) file_get_contents($path), $stored->fileName, $this->clock->now()->toDateString());

                return fn () => $this->import->__invoke(
                    ReferenceDataset::FrameFormulations,
                    FrameFormulationLimit::class,
                    fn (FrameFormulationLimit $row): string => $row->formulation_code.'|'.$row->ingredient,
                    ['ingredient', 'examples', 'limit_kind', 'max_percent', 'max_raw', 'max_header', 'basis', 'formulation_name', 'source_url', 'document_version'],
                    $parsed, $stored, $sourceUrl,
                );
            },
            fn (string $target) => $this->fetch->__invoke($target, $categories),
        );
    }
}
