<?php

namespace App\Models;

use Database\Factories\ObfProductFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One product of Open Beauty Facts sold in Egypt (E-09), with the ingredient list as the pack prints it. Market analysis only: never a compliance source,
 * never joined to the material or usage-range data. Written only by the importer.
 *
 * @property list<string> $categories
 * @property list<string> $countries
 */
class ObfProduct extends Model
{
    /** @use HasFactory<ObfProductFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'code', 'name', 'brand', 'brands_raw', 'category', 'categories', 'countries', 'ingredients_text', 'ingredient_count', 'source_url',
        'source_modified_on', 'retrieved_at', 'confidence', 'row_hash', 'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return HasMany<ObfProductIngredient, $this> */
    public function ingredients(): HasMany
    {
        return $this->hasMany(ObfProductIngredient::class)->orderBy('position');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'categories' => 'array',
            'countries' => 'array',
            'source_modified_on' => 'date:Y-m-d',
            'retrieved_at' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }
}
