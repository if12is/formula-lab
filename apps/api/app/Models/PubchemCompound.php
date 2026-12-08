<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Enums\ReferenceData\PubchemLookupStatus;
use Database\Factories\PubchemCompoundFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What PubChem returned for one CAS number (E-04). Written only by the importer; the substance's own values are never overwritten from here.
 *
 * @property list<array<string, mixed>> $candidates
 * @property list<string> $applied_fields
 */
class PubchemCompound extends Model
{
    /** @use HasFactory<PubchemCompoundFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'cas', 'lookup_status', 'cid', 'molecular_formula', 'molecular_weight', 'iupac_name', 'title', 'candidates', 'substance_id', 'applied_fields',
        'source_url', 'retrieved_at', 'confidence', 'row_hash', 'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return BelongsTo<Substance, $this> */
    public function substance(): BelongsTo
    {
        return $this->belongsTo(Substance::class);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'lookup_status' => PubchemLookupStatus::class,
            'molecular_weight' => DecimalString::class,
            'candidates' => 'array',
            'applied_fields' => 'array',
            'retrieved_at' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }
}
