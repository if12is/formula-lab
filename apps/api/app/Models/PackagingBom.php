<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Enums\Confidence;
use Database\Factories\PackagingBomFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The packaging BOM of one SKU (S-12): its packing configuration, the pack image (a file on a private disk) and its lines.
 * sanad_product_uuid is a soft reference to the finished good in Sanad, which owns the product.
 */
class PackagingBom extends Model
{
    /** @use HasFactory<PackagingBomFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id', 'name', 'sku_code', 'sanad_product_uuid', 'units_per_carton', 'cartons_per_pallet',
        'fill_nominal_ml', 'fill_overfill_pct', 'fill_headspace_pct', 'product_density_g_ml', 'density_source_id', 'density_confidence',
        'image_path', 'image_name', 'image_mime', 'image_size', 'image_sha256', 'note',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'units_per_carton' => 'integer',
            'cartons_per_pallet' => 'integer',
            'image_size' => 'integer',
            'fill_nominal_ml' => DecimalString::class,
            'fill_overfill_pct' => DecimalString::class,
            'fill_headspace_pct' => DecimalString::class,
            'product_density_g_ml' => DecimalString::class,
            'density_confidence' => Confidence::class,
        ];
    }

    /** @return HasMany<PackagingBomLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PackagingBomLine::class)->orderBy('position')->orderBy('created_at')->orderBy('id');
    }

    /** @return BelongsTo<Source, $this> Where the measured product density comes from (H-06). */
    public function densitySource(): BelongsTo
    {
        return $this->belongsTo(Source::class, 'density_source_id');
    }

    public function hasImage(): bool
    {
        return $this->image_path !== null;
    }

    /** Rows with no tenant are the shared catalogue every tenant reads (U-04); a tenant's own rows carry its id. */
    public function tenantRowsMayBeShared(): bool
    {
        return true;
    }
}
