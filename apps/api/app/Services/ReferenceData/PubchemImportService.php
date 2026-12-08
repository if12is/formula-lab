<?php

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\CollectBaseSubstanceCasAction;
use App\Actions\ReferenceData\FetchPubchemSnapshotAction;
use App\Actions\ReferenceData\FillSubstancesFromPubchemAction;
use App\Actions\ReferenceData\ImportKeyedRowsAction;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Models\PubchemCompound;
use App\Support\DTOs\ReferenceImportResult;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\PubchemSnapshotParser;

/**
 * E-04: the PubChem lookup of the base substances through the same runner as every other reference import (raw-file hash, idempotency, one transaction,
 * report, quality report). The raw file is the snapshot of the answers (PubchemSnapshot), so the same answers always give the same hash.
 */
final class PubchemImportService
{
    public function __construct(
        private ReferenceImportRunner $runner,
        private CollectBaseSubstanceCasAction $collect,
        private FetchPubchemSnapshotAction $fetch,
        private PubchemSnapshotParser $parser,
        private ImportKeyedRowsAction $import,
        private FillSubstancesFromPubchemAction $fill,
    ) {}

    /**
     * @param  list<string>  $extraCas  CAS numbers the operator adds to the base list.
     *
     * @throws ReferenceDataFormatException
     */
    public function import(array $extraCas = [], ?string $file = null, bool $force = false, bool $dryRun = false): ReferenceImportResult
    {
        $url = rtrim((string) config('reference_data.pubchem.base_url'), '/').'/compound/name/{cas}/property';

        return $this->runner->run(ReferenceDataset::PubchemCompounds, $url, 'pubchem-snapshot.json', '/./', $file, $force, $dryRun,
            function (string $path, StoredSourceFile $stored, string $sourceUrl) {
                $parsed = $this->parser->parse((string) file_get_contents($path), $stored->fileName);

                return function () use ($parsed, $stored, $sourceUrl) {
                    $import = $this->import->__invoke(
                        ReferenceDataset::PubchemCompounds,
                        PubchemCompound::class,
                        fn (PubchemCompound $row): string => $row->cas,
                        ['lookup_status', 'cid', 'molecular_formula', 'molecular_weight', 'iupac_name', 'title'],
                        $parsed, $stored, $sourceUrl,
                    );
                    $this->fill->__invoke();

                    return $import;
                };
            },
            function (string $target) use ($extraCas): void {
                $base = $this->collect->__invoke($extraCas);

                if ($base['cas'] === []) {
                    throw ReferenceDataFormatException::noRows('the base substance list');
                }

                $this->fetch->__invoke($target, $base['cas']);
            },
        );
    }
}
