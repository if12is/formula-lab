<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\ImportIfraCategoriesAction;
use App\Actions\ReferenceData\ImportIfraStandardsAction;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\IfraGuidanceParser;
use App\Support\ReferenceData\IfraOverviewParser;
use App\Support\ReferenceData\PdfTextExtractor;
use App\Support\ReferenceData\XlsxSheetReader;

/** E-07 / E-13: brings in the IFRA amendment's standards overview (limits per category) and the guidance's category tables. */
final class IfraImportService
{
    public function __construct(
        private ReferenceImportRunner $runner,
        private XlsxSheetReader $sheet,
        private IfraOverviewParser $overviewParser,
        private IfraGuidanceParser $guidanceParser,
        private PdfTextExtractor $pdfText,
        private ImportIfraStandardsAction $importStandards,
        private ImportIfraCategoriesAction $importCategories,
    ) {}

    /** @throws ReferenceDataFormatException */
    public function importStandards(?string $localFile = null, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        $url = (string) config('reference_data.ifra.overview_url');

        return $this->runner->run(
            ReferenceDataset::IfraStandards,
            $url,
            basename($url),
            '/^PK/',
            $localFile,
            $force,
            $dryRun,
            function (string $path, StoredSourceFile $file, string $sourceUrl) {
                $parse = $this->overviewParser->parse($this->sheet->rows($path), $file->fileName, (string) config('reference_data.ifra.amendment_label'));

                return fn () => $this->importStandards->__invoke($parse, $file, $sourceUrl);
            },
        );
    }

    /** @throws ReferenceDataFormatException */
    public function importCategories(?string $localFile = null, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        $url = (string) config('reference_data.ifra.guidance_url');

        return $this->runner->run(
            ReferenceDataset::IfraCategories,
            $url,
            basename($url),
            '/^%PDF/',
            $localFile,
            $force,
            $dryRun,
            function (string $path, StoredSourceFile $file, string $sourceUrl) {
                $texts = $this->pdfText->extract($path);

                if ($texts === null) {
                    throw ReferenceDataFormatException::textExtractionUnavailable($file->fileName);
                }

                $parse = $this->guidanceParser->parse($texts['layout'], $texts['raw'], $file->fileName);

                return fn () => $this->importCategories->__invoke($parse, $file, $sourceUrl, config('reference_data.ifra.amendment_label').' guidance');
            },
        );
    }
}
