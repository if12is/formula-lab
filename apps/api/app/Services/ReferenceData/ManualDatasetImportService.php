<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\ImportKeyedRowsAction;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Models\CodexOilValue;
use App\Models\DidEntry;
use App\Support\DTOs\ReferenceFileParse;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\CodexTableParser;
use App\Support\ReferenceData\DidTableParser;
use Illuminate\Database\Eloquent\Model;

/**
 * E-02 / E-05: brings in a table a person typed out of a standard (Codex CXS 210/211, the DID list) from a CSV in the extraction template, through the
 * same runner as every other import (hash, idempotency, one transaction, report, quality report). There is no download: these sources are opened by
 * a person; without a file the import says so and stores nothing.
 */
final class ManualDatasetImportService
{
    public function __construct(
        private ReferenceImportRunner $runner,
        private CodexTableParser $codex,
        private DidTableParser $did,
        private ImportKeyedRowsAction $import,
    ) {}

    /** @throws ReferenceDataFormatException */
    public function importCodex(?string $file, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        return $this->run(ReferenceDataset::CodexOils, $file, $force, $dryRun, 'php artisan etl:codex --file=<codex.csv>',
            fn (string $csv, string $name): ReferenceFileParse => $this->codex->parse($csv, $name),
            CodexOilValue::class,
            fn (CodexOilValue $row): string => $row->standard->value.'|'.$row->oil_key.'|'.$row->property,
            ['oil_name', 'unit', 'condition_note', 'min_value', 'max_value', 'raw_text', 'source_url', 'source_page', 'document_version', 'retrieved_at', 'reviewed_by', 'review_status'],
        );
    }

    /** @throws ReferenceDataFormatException */
    public function importDid(?string $file, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        return $this->run(ReferenceDataset::DidList, $file, $force, $dryRun, 'php artisan etl:did --file=<did.csv>',
            fn (string $csv, string $name): ReferenceFileParse => $this->did->parse($csv, $name),
            DidEntry::class,
            fn (DidEntry $row): string => $row->did_number,
            ['name', 'cas_raw', 'ec_raw', 'parameters', 'source_url', 'document_version', 'retrieved_at', 'reviewed_by', 'review_status'],
        );
    }

    /**
     * @param  callable(string, string): ReferenceFileParse  $parse
     * @param  class-string<Model>  $model
     */
    private function run(ReferenceDataset $dataset, ?string $file, bool $force, bool $dryRun, string $command, callable $parse, string $model, callable $keyOf, array $compare): ReferenceImportResult
    {
        if ($file === null) {
            throw ReferenceDataFormatException::manualSourceRequired($dataset->label(), (string) config('reference_data.licences.'.$dataset->licenceKey().'.source'), $command);
        }

        return $this->runner->run($dataset, '', '', '/./', $file, $force, $dryRun,
            function (string $path, StoredSourceFile $stored, string $sourceUrl) use ($parse, $dataset, $model, $keyOf, $compare) {
                $parsed = $parse((string) file_get_contents($path), $stored->fileName);

                return fn () => $this->import->__invoke($dataset, $model, $keyOf, $compare, $parsed, $stored, $sourceUrl);
            },
        );
    }
}
