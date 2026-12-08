<?php

namespace App\Models;

use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\ReferenceWatchAcknowledgementFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person's "I read this flagged change" (who, when, a note). Append-only; it applies nothing to any reference table. */
class ReferenceWatchAcknowledgement extends Model
{
    /** @use HasFactory<ReferenceWatchAcknowledgementFactory> */
    use HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = ['reference_watch_check_id', 'user_id', 'acknowledged_at', 'note'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('reference_watch_acknowledgements'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('reference_watch_acknowledgements'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['acknowledged_at' => 'datetime'];
    }

    /** @return BelongsTo<ReferenceWatchCheck, $this> */
    public function check(): BelongsTo
    {
        return $this->belongsTo(ReferenceWatchCheck::class, 'reference_watch_check_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
