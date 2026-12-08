<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Enums\Shipping\ShippingDocumentKind;
use App\Enums\Shipping\ShippingDocumentStatus;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\ShippingDocumentExtractionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier invoice or bill of lading as the model read it (P-12): the stored file with its hash and the DRAFT shipment it proposed. Append-only:
 * the status is the latest event, never a column, so a decision can be neither edited nor undone.
 */
class ShippingDocumentExtraction extends Model
{
    /** @use HasFactory<ShippingDocumentExtractionFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'uploaded_by', 'file_path', 'file_name', 'file_mime', 'file_size', 'file_sha256', 'document_kind', 'text_check',
        'model', 'input_tokens', 'output_tokens', 'draft', 'missing', 'raw_answer', 'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('shipping_document_extractions'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('shipping_document_extractions'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'document_kind' => ShippingDocumentKind::class,
            'draft' => 'array',
            'missing' => 'array',
            'raw_answer' => 'array',
            'created_at' => 'datetime',
            'file_size' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasMany<ShippingDocumentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ShippingDocumentEvent::class)->orderBy('id');
    }

    public function currentEvent(): ?ShippingDocumentEvent
    {
        return $this->events()->reorder('id', 'desc')->first();
    }

    public function status(): ShippingDocumentStatus
    {
        return $this->currentEvent()?->status ?? ShippingDocumentStatus::Extracted;
    }
}
