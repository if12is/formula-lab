<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Enums\ReferenceData\CosingAnnex;
use Database\Factories\CosingEntryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry of an annex of Regulation (EC) No 1223/2009 as CosIng exports it, with where and when it was read. Written only by the importer. */
class CosingEntry extends Model
{
    /** @use HasFactory<CosingEntryFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'annex', 'ref_number', 'entry_key', 'chemical_name', 'inci_name', 'cas_raw', 'cas_numbers', 'ec_raw', 'colour', 'product_type',
        'max_concentration_raw', 'max_percent', 'other', 'conditions', 'regulation', 'other_regulations', 'sccs_opinions', 'iupac_name',
        'identified_ingredients', 'cmr', 'updated_on', 'document_version', 'source_url', 'retrieved_at', 'confidence', 'row_hash',
        'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'annex' => CosingAnnex::class,
            'cas_numbers' => 'array',
            'max_percent' => DecimalString::class,
            'updated_on' => 'date:Y-m-d',
            'retrieved_at' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ReferenceImport, $this> */
    public function lastImport(): BelongsTo
    {
        return $this->belongsTo(ReferenceImport::class, 'last_import_id');
    }
}
