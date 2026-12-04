<?php

namespace App\Support\DTOs;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\ReferenceImport;

/** The outcome of one `etl:*` run: the import record (null when the file was byte-identical to the last import and nothing was done), and where the report went. */
final readonly class ReferenceImportResult
{
    public function __construct(
        public ReferenceDataset $dataset,
        public ?ReferenceImport $import,
        public bool $unchanged,
        public bool $dryRun,
        public ?string $reportPath,
        public string $fileSha256,
    ) {}
}
