<?php

namespace App\Models;

use App\Casts\EncryptedJson;
use App\Concerns\BelongsToTenant;
use App\Concerns\HasEncryptedComposition;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Models\Contracts\EncryptsComposition;
use Database\Factories\FormulaPublicationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One push of a finished good to Sanad: the details sent, the hashed decision that allowed it and where it went. Append-only. */
class FormulaPublication extends Model implements EncryptsComposition
{
    /** @use HasFactory<FormulaPublicationFactory> */
    use BelongsToTenant, HasEncryptedComposition, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'formula_id', 'cost_approval_id', 'sanad_product_uuid', 'mode', 'outbox_id', 'details', 'decision', 'decision_hash', 'decision_override_id', 'published_by', 'published_at',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('formula_publications'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('formula_publications'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['details' => EncryptedJson::class, 'decision' => EncryptedJson::class, 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Formula, $this> */
    public function formula(): BelongsTo
    {
        return $this->belongsTo(Formula::class);
    }

    /** @return BelongsTo<FormulaCostApproval, $this> */
    public function costApproval(): BelongsTo
    {
        return $this->belongsTo(FormulaCostApproval::class, 'cost_approval_id');
    }

    public function compositionTenantId(): string
    {
        return $this->ownCompositionTenantId();
    }

    /** @return list<string> */
    public function encryptedColumns(): array
    {
        return ['details', 'decision'];
    }
}
