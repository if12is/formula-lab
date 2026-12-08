<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Enums\Confidence;
use Database\Factories\ShipmentLineFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One material of a shipment: the quantity invoiced (a mass unit), the invoice price per that unit in the shipment currency, and the
 * optional figures a charge may be allocated by (volume, packages) or a duty worked from (the line's own duty rate, with its own source).
 * A line's source is the shipment's document unless it names another.
 */
class ShipmentLine extends Model
{
    /** @use HasFactory<ShipmentLineFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id', 'shipment_id', 'trade_material_id', 'quantity', 'unit', 'unit_price', 'volume', 'volume_unit', 'packages',
        'duty_rate_pct', 'duty_source_id', 'duty_confidence', 'source_id', 'confidence', 'position',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => DecimalString::class,
            'unit_price' => DecimalString::class,
            'volume' => DecimalString::class,
            'packages' => DecimalString::class,
            'duty_rate_pct' => DecimalString::class,
            'duty_confidence' => Confidence::class,
            'confidence' => Confidence::class,
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<TradeMaterial, $this> */
    public function tradeMaterial(): BelongsTo
    {
        return $this->belongsTo(TradeMaterial::class);
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /** @return BelongsTo<Source, $this> */
    public function dutySource(): BelongsTo
    {
        return $this->belongsTo(Source::class, 'duty_source_id');
    }

    /** Rows with no tenant are the shared catalogue every tenant reads (U-04); a tenant's own rows carry its id. */
    public function tenantRowsMayBeShared(): bool
    {
        return true;
    }
}
