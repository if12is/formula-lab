<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Casts\EncryptedComposition;
use App\Concerns\Auditable;
use App\Concerns\BelongsToTenantThrough;
use App\Concerns\HasEncryptedComposition;
use App\Enums\Confidence;
use App\Enums\LabProperty;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Models\Contracts\EncryptsComposition;
use App\Services\Crypto\TenantKeyring;
use Database\Factories\LabMeasurementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A sourced measured value of a trial (value, unit, method, instrument, time, confidence). Append-only, also by trigger. */
class LabMeasurement extends Model implements EncryptsComposition
{
    /** @use HasFactory<LabMeasurementFactory> */
    use Auditable, BelongsToTenantThrough, HasEncryptedComposition, HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'lab_trial_id', 'property', 'value', 'unit', 'salt_pct', 'lab_protocol_id', 'method', 'instrument', 'measured_at', 'confidence', 'note', 'recorded_by',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('lab_measurements'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('lab_measurements'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'property' => LabProperty::class,
            'value' => DecimalString::class,
            'salt_pct' => DecimalString::class,
            'confidence' => Confidence::class,
            'measured_at' => 'datetime',
            'created_at' => 'datetime',
            'note' => EncryptedComposition::class.':'.EncryptedComposition::TEXT,
        ];
    }

    /** @return BelongsTo<LabTrial, $this> */
    public function trial(): BelongsTo
    {
        return $this->belongsTo(LabTrial::class, 'lab_trial_id');
    }

    /** @return BelongsTo<LabProtocol, $this> */
    public function protocol(): BelongsTo
    {
        return $this->belongsTo(LabProtocol::class, 'lab_protocol_id');
    }

    /** @return array{0: string, 1: class-string<Model>} A child row belongs to the tenant of its parent (U-04). */
    public static function tenantParent(): array
    {
        return ['lab_trial_id', LabTrial::class];
    }

    public function compositionTenantId(): string
    {
        return app(TenantKeyring::class)->tenantIdForRow('lab_trials', (string) ($this->getAttributes()['lab_trial_id'] ?? ''));
    }

    /** @return list<string> */
    public function encryptedColumns(): array
    {
        return ['note'];
    }
}
