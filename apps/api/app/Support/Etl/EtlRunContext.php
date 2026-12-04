<?php

namespace App\Support\Etl;

use App\Support\DTOs\ReferenceImportResult;

/** What one tracked `etl:*` run collects while it works: the datasets it read, what went wrong, and why it did not start (if it did not). It becomes the run's summary. */
final class EtlRunContext
{
    /** @var list<array<string, mixed>> */
    private array $datasets = [];

    /** @var list<string> */
    private array $failures = [];

    private ?string $skipReason = null;

    /** @var array<string, mixed> */
    private array $notes = [];

    public function result(ReferenceImportResult $result): void
    {
        $import = $result->import;
        $this->datasets[] = [
            'dataset' => $result->dataset->value,
            'unchanged_file' => $result->unchanged,
            'dry_run' => $result->dryRun,
            'import_id' => $import?->getKey(),
            'rows_read' => $import?->rows_read,
            'rows_new' => $import?->rows_new,
            'rows_changed' => $import?->rows_changed,
            'rows_removed' => $import?->rows_removed,
            'sha256' => $result->fileSha256,
        ];
    }

    public function failure(string $message): void
    {
        $this->failures[] = $message;
    }

    public function skip(string $reason): void
    {
        $this->skipReason = $reason;
    }

    public function note(string $key, mixed $value): void
    {
        $this->notes[$key] = $value;
    }

    public function hasFailures(): bool
    {
        return $this->failures !== [];
    }

    public function skipReason(): ?string
    {
        return $this->skipReason;
    }

    /** @return list<string> */
    public function failures(): array
    {
        return $this->failures;
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return array_filter(['datasets' => $this->datasets, 'skipped' => $this->skipReason, 'failures' => $this->failures ?: null] + $this->notes, fn (mixed $value): bool => $value !== null && $value !== []) ?: ['datasets' => []];
    }
}
