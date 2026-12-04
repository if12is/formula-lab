<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\ImportCosingAnnexAction;
use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\CosingCsvParser;

/** E-01: brings one CosIng annex in from its CSV export (downloaded, or a file the operator supplies). */
final class CosingImportService
{
    public function __construct(
        private ReferenceImportRunner $runner,
        private CosingCsvParser $parser,
        private ImportCosingAnnexAction $import,
    ) {}

    /**
     * @param  string|null  $localFile  A CSV on disk instead of downloading; the import then records that it was read from a local file.
     * @param  bool  $force  Import even when the file is byte-identical to the last import's.
     * @param  bool  $dryRun  Do everything, report it, and keep nothing.
     *
     * @throws ReferenceDataFormatException
     */
    public function import(CosingAnnex $annex, ?string $localFile = null, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        $url = str_replace('{annex}', $annex->value, (string) config('reference_data.cosing.export_url'));

        return $this->runner->run(
            ReferenceDataset::forAnnex($annex),
            $url,
            "cosing-annex-{$annex->value}.csv",
            '/^"/',
            $localFile,
            $force,
            $dryRun,
            function (string $path, StoredSourceFile $file, string $sourceUrl) use ($annex) {
                $parse = $this->parser->parse((string) file_get_contents($path), $annex, $file->fileName);

                return fn () => $this->import->__invoke($annex, $parse, $file, $sourceUrl);
            },
        );
    }
}
