<?php

namespace App\Models;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Etl\EtlTrigger;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\EtlRunFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of an `etl:*` command, scheduled or by hand: when, how long, the result and a short summary (datasets read, rows new/changed/removed).
 * Append-only, like backup_runs: a failed run stays visible.
 *
 * @property array<string, mixed>|null $summary
 */
class EtlRun extends Model
{
    /** @use HasFactory<EtlRunFactory> */
    use HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = ['job', 'trigger', 'status', 'failure_reason', 'summary', 'started_at', 'finished_at', 'duration_ms'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('etl_runs'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('etl_runs'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'job' => EtlJob::class,
            'trigger' => EtlTrigger::class,
            'status' => EtlRunStatus::class,
            'summary' => 'array',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
