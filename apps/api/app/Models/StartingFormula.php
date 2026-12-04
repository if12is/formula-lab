<?php

namespace App\Models;

use App\Enums\Confidence;
use App\Enums\StartingPoints\StartingBasis;
use App\Enums\StartingPoints\StartingFormulaStatus;
use Database\Factories\StartingFormulaFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A full formula a source published (SP-1): always a suggestion, never approved. */
class StartingFormula extends Model
{
    /** @use HasFactory<StartingFormulaFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['product_family_id', 'code', 'name_ar', 'name_en', 'basis', 'importable', 'not_importable_reason', 'lines', 'extra_lines', 'total_pct', 'source_id', 'confidence', 'locator', 'quote', 'note', 'status', 'retrieved_on'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'basis' => StartingBasis::class,
            'status' => StartingFormulaStatus::class,
            'confidence' => Confidence::class,
            'importable' => 'boolean',
            'lines' => 'array',
            'extra_lines' => 'array',
            'retrieved_on' => 'date:Y-m-d',
        ];
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_ar;
    }

    /** @return BelongsTo<ProductFamily, $this> */
    public function family(): BelongsTo
    {
        return $this->belongsTo(ProductFamily::class, 'product_family_id');
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
