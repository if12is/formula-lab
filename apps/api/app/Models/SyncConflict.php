<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Enums\Sync\SyncConflictReason;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\SyncConflictFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A pushed change parked because the server moved: both sides as they were, which device sent it, when. Append-only; the decision is a separate row. */
class SyncConflict extends Model
{
    /** @use HasFactory<SyncConflictFactory> */
    use BelongsToTenant, HasFactory;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'device_id', 'table_name', 'record_id', 'idempotency_key', 'reason', 'base_version', 'server_version', 'local_state', 'server_state'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('sync_conflicts'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('sync_conflicts'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reason' => SyncConflictReason::class, 'local_state' => 'array', 'server_state' => 'array', 'detected_at' => 'datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasOne<SyncConflictDecision, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(SyncConflictDecision::class);
    }
}
