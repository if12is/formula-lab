<?php

namespace App\Models;

use Database\Factories\ObfProductIngredientFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One ingredient of an Open Beauty Facts product at its position on the pack (E-09). Rewritten with its product by the importer. */
class ObfProductIngredient extends Model
{
    /** @use HasFactory<ObfProductIngredientFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['obf_product_id', 'position', 'name', 'tag'];

    /** @return BelongsTo<ObfProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(ObfProduct::class, 'obf_product_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
