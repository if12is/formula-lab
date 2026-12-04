<?php

namespace App\Models;

use App\Enums\ReferenceData\ReviewStatus;
use Database\Factories\DidEntryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One substance of the DID list (Detergents Ingredients Database) with the parameters typed in from the list; each parameter keeps its label, unit, page
 * and the text as written. Written only by the importer.
 *
 * @property array<string, array<string, mixed>> $parameters
 */
class DidEntry extends Model
{
    /** @use HasFactory<DidEntryFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'did_number', 'name', 'cas_raw', 'cas_numbers', 'ec_raw', 'parameters', 'source_url', 'document_version', 'retrieved_at', 'confidence',
        'extracted_by', 'reviewed_by', 'reviewed_on', 'review_status', 'row_hash', 'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'review_status' => ReviewStatus::class,
            'cas_numbers' => 'array',
            'parameters' => 'array',
            'retrieved_at' => 'date:Y-m-d',
            'reviewed_on' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }
}
