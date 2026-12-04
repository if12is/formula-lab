<?php

namespace App\Models;

use Database\Factories\IfraProductTypeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A product type the IFRA guidance places in a category (its Table 12), worded as printed. */
class IfraProductType extends Model
{
    /** @use HasFactory<IfraProductTypeFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['category_code', 'product_type', 'product_type_hash', 'source_url', 'retrieved_at', 'document_version', 'confidence', 'first_import_id', 'last_import_id', 'removed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['retrieved_at' => 'date:Y-m-d', 'removed_at' => 'datetime'];
    }
}
