<?php

namespace App\Models;

use App\Concerns\BelongsToTenantTrail;
use App\Enums\UserEventType;
use App\Exceptions\Domain\ImmutableRecordException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing that happened to an account (U-01): created, signed in, role changed, disabled, enabled, password changed. Append-only (also a database trigger). Belongs to the tenant of the account it is about (U-04). */
class UserAccessEvent extends Model
{
    use BelongsToTenantTrail, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'user_id', 'actor_id', 'event', 'before', 'after', 'reason', 'ip_address', 'occurred_at'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('user_access_events'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('user_access_events'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event' => UserEventType::class,
            'before' => 'array',
            'after' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
