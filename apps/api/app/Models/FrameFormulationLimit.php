<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Enums\ReferenceData\FrameLimitKind;
use Database\Factories\FrameFormulationLimitFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One ingredient class of one UK frame formulation with its maximum concentration as the page printed it (E-03). Written only by the importer. */
class FrameFormulationLimit extends Model
{
    /** @use HasFactory<FrameFormulationLimitFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'category_code', 'category_name', 'formulation_code', 'formulation_name', 'formulation_number_raw', 'position', 'ingredient', 'examples',
        'limit_kind', 'max_percent', 'max_raw', 'max_header', 'basis', 'source_url', 'document_version', 'retrieved_at', 'confidence', 'row_hash',
        'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'limit_kind' => FrameLimitKind::class,
            'max_percent' => DecimalString::class,
            'retrieved_at' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }
}
