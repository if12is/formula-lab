<?php

namespace App\Models;

use App\Enums\Confidence;
use App\Enums\StartingPoints\StartingBasis;
use Database\Factories\StartingPointFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A sourced range for one role of a product family (SP-1): a suggestion with its source, locator, quote and confidence. */
class StartingPoint extends Model
{
    /** @use HasFactory<StartingPointFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['product_family_id', 'range_key', 'role', 'material_class', 'context', 'basis', 'min_pct', 'typical_pct', 'max_pct', 'source_id', 'confidence', 'locator', 'quote', 'note', 'derived', 'retrieved_on'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'basis' => StartingBasis::class,
            'confidence' => Confidence::class,
            'derived' => 'boolean',
            'retrieved_on' => 'date:Y-m-d',
        ];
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
