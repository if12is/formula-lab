<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\ReferenceImport;
use App\Models\SoapOilRecord;
use App\Support\DTOs\ReferenceFileParse;
use App\Support\DTOs\StoredSourceFile;

/** E-08: writes the soapformulator.com records the way every keyed import is written (new, changed, removed-but-never-deleted, returned; ImportKeyedRowsAction). */
final class ImportSoapOilRecordsAction
{
    public function __construct(private ImportKeyedRowsAction $rows) {}

    public function __invoke(ReferenceFileParse $parse, StoredSourceFile $file, string $sourceUrl): ReferenceImport
    {
        return $this->rows->__invoke(
            ReferenceDataset::SoapOils,
            SoapOilRecord::class,
            fn (SoapOilRecord $row): string => $row->oil_key,
            ['name', 'category', 'inci', 'sap_min', 'sap_typical', 'sap_max', 'iodine_min', 'iodine_typical', 'iodine_max', 'fatty_acids', 'disputed_note', 'not_for_soap_note', 'primary_publisher', 'primary_document', 'primary_url'],
            $parse,
            $file,
            $sourceUrl,
        );
    }
}
