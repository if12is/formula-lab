<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Enums\Confidence;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeMode;
use App\Enums\Landed\ChargeType;
use Database\Factories\ShipmentChargeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One charge of a shipment (freight, duty, clearance, financing, insurance, port, other): its amount in its own currency, and the basis it
 * is allocated over the lines by (chosen per charge). A duty may instead be worked from each line's own rate (mode `line_rates`, no amount).
 * `vat_base` says whether input VAT is charged on it too.
 */
class ShipmentCharge extends Model
{
    /** @use HasFactory<ShipmentChargeFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id', 'shipment_id', 'type', 'mode', 'amount', 'currency', 'allocation_basis', 'vat_base',
        'source_id', 'confidence', 'note', 'position',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => ChargeType::class,
            'mode' => ChargeMode::class,
            'amount' => DecimalString::class,
            'allocation_basis' => AllocationBasis::class,
            'vat_base' => 'boolean',
            'confidence' => Confidence::class,
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /** Rows with no tenant are the shared catalogue every tenant reads (U-04); a tenant's own rows carry its id. */
    public function tenantRowsMayBeShared(): bool
    {
        return true;
    }
}
