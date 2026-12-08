<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\DataQualityRunFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** X-01: one data-quality snapshot (when, by whom, which engine, the hash of what was counted and the engine's report). Append-only. */
class DataQualityRun extends Model
{
    /** @use HasFactory<DataQualityRunFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'taken_at', 'taken_by', 'engine_version', 'input_hash', 'uses_count', 'formulas_count', 'report'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('data_quality_runs'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('data_quality_runs'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['taken_at' => 'datetime', 'report' => 'array', 'uses_count' => 'integer', 'formulas_count' => 'integer'];
    }

    /** @return HasMany<DataQualityUse, $this> */
    public function uses(): HasMany
    {
        return $this->hasMany(DataQualityUse::class, 'run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }
}
