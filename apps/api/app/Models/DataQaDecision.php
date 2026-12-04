<?php

namespace App\Models;

use App\Enums\DataQa\DataQaDecisionKind;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\DataQaDecisionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person's accept or reject of one finding (who, when, why), with the finding as it was and what was applied. Append-only. */
class DataQaDecision extends Model
{
    /** @use HasFactory<DataQaDecisionFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['fingerprint', 'trade_material_id', 'check', 'decision', 'user_id', 'occurred_at', 'reason', 'snapshot', 'applied'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('data_qa_decisions'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('data_qa_decisions'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'decision' => DataQaDecisionKind::class,
            'occurred_at' => 'datetime',
            'snapshot' => 'array',
            'applied' => 'array',
        ];
    }

    /** @return BelongsTo<TradeMaterial, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(TradeMaterial::class, 'trade_material_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
