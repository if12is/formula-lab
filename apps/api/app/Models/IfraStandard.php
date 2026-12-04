<?php

namespace App\Models;

use Database\Factories\IfraStandardFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One IFRA standard (a fragrance ingredient) of an amendment, with its limit per product category in `limits`. Written only by the importer. */
class IfraStandard extends Model
{
    /** @use HasFactory<IfraStandardFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'standard_key', 'name', 'cas_numbers', 'cas_text', 'cas_comment', 'synonyms', 'type_raw', 'types', 'amendment', 'previous_publication_years',
        'last_publication_year', 'implementation_existing', 'implementation_new', 'intrinsic_property', 'flavour_note', 'prohibition_notes',
        'phototoxicity_note', 'restriction_notes', 'specification_notes', 'contributions_other_sources', 'contributions_notes', 'standard_url',
        'overview_url', 'document_version', 'retrieved_at', 'confidence', 'row_hash', 'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cas_numbers' => 'array',
            'types' => 'array',
            'amendment' => 'integer',
            'retrieved_at' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }

    /** @return HasMany<IfraStandardLimit, $this> */
    public function limits(): HasMany
    {
        return $this->hasMany(IfraStandardLimit::class);
    }
}
