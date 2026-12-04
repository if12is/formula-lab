<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Enums\ReferenceData\ReferenceView;
use App\Models\ReferenceImport;

/** What the reference-data screens say about where their rows came from: the latest import of each dataset, and the licence and attribution note. */
final class ReferenceSourceService
{
    /** @return list<array<string, mixed>> One entry per dataset of the view that has been imported. */
    public function sources(ReferenceView $view): array
    {
        $sources = [];

        foreach ($view->datasets() as $dataset) {
            $import = ReferenceImport::query()->where('dataset', $dataset)->latest('created_at')->first();

            if ($import !== null) {
                $sources[] = $this->presentImport($dataset, $import);
            }
        }

        return $sources;
    }

    /** @return array{attribution: string, statement: string, verified: bool, licence: string|null}|null Null on the screens about the imports themselves. */
    public function licence(ReferenceView $view): ?array
    {
        $key = $view->licenceKey();

        return $key === null ? null : config('reference_data.licences.'.$key);
    }

    /** @return array<string, mixed> */
    private function presentImport(ReferenceDataset $dataset, ReferenceImport $import): array
    {
        return [
            'dataset' => $dataset->value,
            'label' => $dataset->label(),
            'version' => $import->document_version,
            'retrieved_on' => $import->retrieved_at->toDateString(),
            'imported_at' => $import->created_at?->toDateTimeString(),
            'file_name' => $import->file_name,
            'file_sha256' => $import->file_sha256,
            'rows_read' => $import->rows_read,
            'rows_new' => $import->rows_new,
            'rows_changed' => $import->rows_changed,
            'rows_removed' => $import->rows_removed,
            'url' => str_starts_with($import->source_url, 'http') ? $import->source_url : null,
            'from_local_file' => str_starts_with($import->source_url, 'local-file:'),
            'confidence' => $dataset->confidence(),
        ];
    }
}
