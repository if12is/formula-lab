<?php

namespace App\Models;

use App\Enums\UsageRanges\UsageRangeLevel;
use Database\Factories\UsageRangeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What was REPORTED for one substance in one product category: how many records, and the lowest, median and highest % w/w among them. A
 * statistic of what manufacturers published, never a limit or a recommendation.
 */
class UsageRange extends Model
{
    /** @use HasFactory<UsageRangeFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'level', 'puc_general_category', 'puc_product_family', 'puc_product_type', 'substance_key', 'dtxsid', 'cas', 'substance_name',
        'n_records', 'n_documents', 'n_sources', 'min_percent', 'median_percent', 'max_percent', 'basis', 'record_kind',
        'source_url', 'retrieved_at', 'confidence', 'row_hash', 'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'level' => UsageRangeLevel::class,
            'n_records' => 'integer',
            'n_documents' => 'integer',
            'n_sources' => 'integer',
            'retrieved_at' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }
}
