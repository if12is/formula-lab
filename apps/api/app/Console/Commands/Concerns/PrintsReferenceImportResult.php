<?php

namespace App\Console\Commands\Concerns;

use App\Support\DTOs\ReferenceImportResult;

/** The console summary of one reference import, shared by the `etl:*` commands (which use TracksEtlRun too: the result also goes into the run's summary). */
trait PrintsReferenceImportResult
{
    private function printResult(ReferenceImportResult $result): void
    {
        $this->recordEtlResult($result);
        $dataset = $result->dataset->label();

        if ($result->unchanged) {
            $this->line(__('reference_data.command.unchanged', ['dataset' => $dataset, 'sha' => substr($result->fileSha256, 0, 12)]));

            return;
        }

        $import = $result->import;
        $this->line(__($result->dryRun ? 'reference_data.command.dry_run_done' : 'reference_data.command.done', [
            'dataset' => $dataset,
            'version' => $import->document_version ?? '-',
            'read' => $import->rows_read,
            'new' => $import->rows_new,
            'changed' => $import->rows_changed,
            'removed' => $import->rows_removed,
            'unchanged' => $import->rows_unchanged,
            'sha' => substr($import->file_sha256, 0, 12),
        ]));

        if ($result->reportPath !== null) {
            $this->line(__('reference_data.command.report_at', ['path' => $result->reportPath]));
        }
    }
}
