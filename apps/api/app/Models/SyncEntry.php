<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Enums\Sync\SyncEntryStatus;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\SyncEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The answer the server gave to one pushed outbox entry, kept so a replay of the same idempotency key applies nothing again. Append-only. */
class SyncEntry extends Model
{
    /** @use HasFactory<SyncEntryFactory> */
    use BelongsToTenant, HasFactory;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'device_id', 'idempotency_key', 'batch_key', 'table_name', 'record_id', 'op', 'base_version', 'status', 'reason', 'reason_params', 'server_version', 'conflict_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('sync_entries'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('sync_entries'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => SyncEntryStatus::class, 'reason_params' => 'array', 'received_at' => 'datetime'];
    }

    /** @return BelongsTo<SyncConflict, $this> */
    public function conflict(): BelongsTo
    {
        return $this->belongsTo(SyncConflict::class, 'conflict_id');
    }
}
