<?php

namespace App\Models;

use App\Concerns\BelongsToTenantThrough;
use App\Enums\Shipping\ShippingDocumentStatus;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\ShippingDocumentEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of a shipping-document reading: extracted, then confirmed or rejected by a person (who and when). Append-only. */
class ShippingDocumentEvent extends Model
{
    /** @use HasFactory<ShippingDocumentEventFactory> */
    use BelongsToTenantThrough, HasFactory;

    public $timestamps = false;

    protected $fillable = ['shipping_document_extraction_id', 'status', 'user_id', 'occurred_at', 'reason', 'decisions', 'shipment_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('shipping_document_events'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('shipping_document_events'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => ShippingDocumentStatus::class, 'occurred_at' => 'datetime', 'decisions' => 'array'];
    }

    /** @return BelongsTo<ShippingDocumentExtraction, $this> */
    public function extraction(): BelongsTo
    {
        return $this->belongsTo(ShippingDocumentExtraction::class, 'shipping_document_extraction_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: string, 1: class-string<Model>} A child row belongs to the tenant of its parent (U-04). */
    public static function tenantParent(): array
    {
        return ['shipping_document_extraction_id', ShippingDocumentExtraction::class];
    }
}
