<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\ImportSoapOilRecordsAction;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\SoapOilsParser;

/**
 * E-08: brings in the open oil database of soapformulator.com through the same runner as every other import: the one JSON file is downloaded (or the file the
 * operator supplies is read), hashed, skipped when identical to the last one, parsed, written in one transaction and reported. The quality report then
 * compares it with the Codex ranges (BuildImportQualityAction).
 */
final class SoapOilsImportService
{
    public function __construct(
        private ReferenceImportRunner $runner,
        private SoapOilsParser $parser,
        private ImportSoapOilRecordsAction $import,
    ) {}

    /** @throws ReferenceDataFormatException */
    public function import(?string $file, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        $url = (string) config('reference_data.soap_oils.data_url');

        return $this->runner->run(ReferenceDataset::SoapOils, $url, basename($url), '/^\s*\{/', $file, $force, $dryRun,
            function (string $path, StoredSourceFile $stored, string $sourceUrl) {
                $parsed = $this->parser->parse((string) file_get_contents($path), $stored->fileName);

                return fn () => $this->import->__invoke($parsed, $stored, $sourceUrl);
            },
        );
    }
}
