<?php

namespace App\Models;

use App\Enums\ReferenceData\ReferenceDataset;
use Database\Factories\ReferenceImportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of an `etl:*` import: which file (URL, SHA-256, version), when it was read, and what it changed (new, changed, removed) with the gaps
 * the file left. The reports of the runs are the history of the reference tables.
 *
 * @property array<string, mixed> $report
 * @property array<string, mixed> $gaps
 */
class ReferenceImport extends Model
{
    /** @use HasFactory<ReferenceImportFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'dataset', 'source_url', 'retrieved_at', 'document_version', 'file_name', 'file_sha256', 'file_bytes', 'stored_path',
        'rows_read', 'rows_new', 'rows_changed', 'rows_removed', 'rows_unchanged', 'gaps', 'report', 'licence_note', 'quality',
    ];

    /**
     * Newest import first. `seq` is monotonic; `created_at` has second precision and ties.
     *
     * @param  Builder<ReferenceImport>  $query
     */
    public function scopeNewestFirst(Builder $query): void
    {
        $query->orderByDesc('seq');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dataset' => ReferenceDataset::class,
            'retrieved_at' => 'date:Y-m-d',
            'gaps' => 'array',
            'report' => 'array',
            'quality' => 'array',
        ];
    }
}
