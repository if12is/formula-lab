<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Enums\Confidence;
use App\Enums\TaxMode;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Formula Lab's own record of a shipment of materials (G-07): the header of the landed-cost overlay. The purchase itself lives in Sanad, which
 * is only referenced by `sanad_purchase_uuid` (a plain uuid, no foreign key). `fx_mode` says where the invoice currency's dated rate comes
 * from: `table` (the exchange_rates lookup on the shipment date) or `manual` (a rate typed on the shipment, with its own source).
 */
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    public const FX_TABLE = 'table';

    public const FX_MANUAL = 'manual';

    protected $fillable = [
        'tenant_id', 'reference', 'supplier_name', 'supplier_ref', 'sanad_purchase_uuid', 'shipment_date', 'currency',
        'fx_mode', 'fx_rate', 'fx_rate_date', 'fx_source_id', 'fx_confidence', 'source_id',
        'vat_mode', 'vat_rate_pct', 'vat_recoverable', 'note',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'shipment_date' => 'date:Y-m-d',
            'fx_rate' => DecimalString::class,
            'fx_rate_date' => 'date:Y-m-d',
            'fx_confidence' => Confidence::class,
            'vat_mode' => TaxMode::class,
            'vat_rate_pct' => DecimalString::class,
            'vat_recoverable' => 'boolean',
        ];
    }

    /** @return HasMany<ShipmentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ShipmentLine::class)->orderBy('position')->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<ShipmentCharge, $this> */
    public function charges(): HasMany
    {
        return $this->hasMany(ShipmentCharge::class)->orderBy('position')->orderBy('created_at')->orderBy('id');
    }

    /** @return BelongsTo<Source, $this> The document the invoice figures come from. */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /** @return BelongsTo<Source, $this> */
    public function fxSource(): BelongsTo
    {
        return $this->belongsTo(Source::class, 'fx_source_id');
    }

    public function usesManualRate(): bool
    {
        return $this->fx_mode === self::FX_MANUAL;
    }

    /** Rows with no tenant are the shared catalogue every tenant reads (U-04); a tenant's own rows carry its id. */
    public function tenantRowsMayBeShared(): bool
    {
        return true;
    }
}
