<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\FetchObfDumpAction;
use App\Actions\ReferenceData\ImportObfProductsAction;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\ObfDumpParser;

/**
 * E-09: brings in the Open Beauty Facts products sold in Egypt (a separate market-analysis dataset) through the same runner as every other import: the
 * bulk dump is downloaded (or the file the operator supplies is read), hashed, skipped when identical to the last one, parsed, written in one
 * transaction and reported.
 */
final class ObfImportService
{
    public function __construct(
        private ReferenceImportRunner $runner,
        private ObfDumpParser $parser,
        private ImportObfProductsAction $import,
        private FetchObfDumpAction $fetch,
    ) {}

    /** @throws ReferenceDataFormatException */
    public function import(?string $file, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        $url = (string) config('reference_data.obf.dump_url');

        return $this->runner->run(ReferenceDataset::ObfProducts, $url, basename($url), '/./', $file, $force, $dryRun,
            function (string $path, StoredSourceFile $stored, string $sourceUrl) {
                $parsed = $this->parser->parse($path, $stored->fileName);

                return fn () => $this->import->__invoke($parsed, $stored, $sourceUrl);
            },
            fn (string $target) => $this->fetch->__invoke($url, $target),
        );
    }
}
