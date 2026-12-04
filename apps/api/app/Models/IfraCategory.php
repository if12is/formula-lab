<?php

namespace App\Models;

use Database\Factories\IfraCategoryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One IFRA product category (1, 2, 3, 4, 5A to 5D, 6, 7A/7B, 8, 9, 10A/10B, 11A/11B, 12) with the guidance's wording for its group. */
class IfraCategory extends Model
{
    /** @use HasFactory<IfraCategoryFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['code', 'group_code', 'position', 'description', 'source_url', 'retrieved_at', 'document_version', 'confidence', 'last_import_id', 'removed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer', 'retrieved_at' => 'date:Y-m-d', 'removed_at' => 'datetime'];
    }
}
