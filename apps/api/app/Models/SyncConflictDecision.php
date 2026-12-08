<?php

namespace App\Models;

use App\Concerns\BelongsToTenantThrough;
use App\Enums\Sync\SyncResolution;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\SyncConflictDecisionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person's decision on a sync conflict (who, when, why, what was applied). One per conflict; never changed afterwards. */
class SyncConflictDecision extends Model
{
    /** @use HasFactory<SyncConflictDecisionFactory> */
    use BelongsToTenantThrough, HasFactory;

    public $timestamps = false;

    protected $fillable = ['sync_conflict_id', 'decision', 'reason', 'merged_row', 'user_id', 'applied', 'result_version'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('sync_conflict_decisions'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('sync_conflict_decisions'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['decision' => SyncResolution::class, 'merged_row' => 'array', 'applied' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<SyncConflict, $this> */
    public function conflict(): BelongsTo
    {
        return $this->belongsTo(SyncConflict::class, 'sync_conflict_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: string, 1: class-string<Model>} A child row belongs to the tenant of its parent (U-04). */
    public static function tenantParent(): array
    {
        return ['sync_conflict_id', SyncConflict::class];
    }
}
