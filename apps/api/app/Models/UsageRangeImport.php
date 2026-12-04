<?php

namespace App\Models;

use Database\Factories\UsageRangeImportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of `etl:cpdat`: the file it read (URL, SHA-256), how many of its rows were in scope, used and left out (and why), and what it changed.
 *
 * @property array<string, int> $rows_excluded
 * @property array<string, mixed> $filters
 */
class UsageRangeImport extends Model
{
    /** @use HasFactory<UsageRangeImportFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'dataset', 'source_url', 'retrieved_at', 'document_version', 'file_name', 'file_sha256', 'file_bytes', 'stored_path',
        'rows_read', 'rows_in_scope', 'rows_used', 'rows_excluded', 'filters', 'groups_new', 'groups_changed', 'groups_removed', 'groups_unchanged', 'licence_note',
    ];

    /**
     * Newest import first. `seq` is monotonic; `created_at` has second precision and ties.
     *
     * @param  Builder<UsageRangeImport>  $query
     */
    public function scopeNewestFirst(Builder $query): void
    {
        $query->orderByDesc('seq');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['retrieved_at' => 'date:Y-m-d', 'rows_excluded' => 'array', 'filters' => 'array'];
    }
}
