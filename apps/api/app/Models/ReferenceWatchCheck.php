<?php

namespace App\Models;

use App\Enums\Confidence;
use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Enums\ReferenceData\ReferenceWatchSource;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\ReferenceWatchCheckFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One look at a watched page (X-02 / X-03). Append-only: a failed look stays visible, and nothing here changes a reference table.
 *
 * @property array<string, mixed>|null $summary
 */
class ReferenceWatchCheck extends Model
{
    /** @use HasFactory<ReferenceWatchCheckFactory> */
    use HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = ['source_key', 'source_url', 'trigger', 'outcome', 'confidence', 'checked_at', 'http_status', 'content_hash', 'previous_hash', 'summary', 'error', 'synthetic'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('reference_watch_checks'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('reference_watch_checks'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source_key' => ReferenceWatchSource::class,
            'trigger' => EtlTrigger::class,
            'outcome' => ReferenceWatchOutcome::class,
            'confidence' => Confidence::class,
            'summary' => 'array',
            'http_status' => 'integer',
            'synthetic' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    /** @return HasOne<ReferenceWatchAcknowledgement, $this> */
    public function acknowledgement(): HasOne
    {
        return $this->hasOne(ReferenceWatchAcknowledgement::class);
    }
}
