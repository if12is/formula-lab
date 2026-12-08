<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Concerns\BelongsToTenant;
use App\Enums\Production\CostVarianceDirection;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\ProductionBatchCostSnapshotFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Q-06: one run of the engine's actual batch cost on a closed batch (the report, the exact input, both hashes and the price source of every
 * line). Append-only: a re-run is a new row and the older figure stays on record.
 */
class ProductionBatchCostSnapshot extends Model
{
    /** @use HasFactory<ProductionBatchCostSnapshotFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'production_batch_id', 'formula_id', 'formula_version_id', 'production_date', 'window_from', 'window_to', 'allow_quote_fallback',
        'threshold_pct', 'has_gaps', 'total_cost', 'per_unit_cost', 'calculated_unit_cost', 'variance_amount', 'variance_pct', 'variance_direction', 'verdict',
        'input', 'report', 'context', 'input_hash', 'output_hash', 'engine_version', 'computed_by', 'computed_at',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('production_batch_cost_snapshots'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('production_batch_cost_snapshots'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'production_date' => 'date',
            'window_from' => 'date',
            'window_to' => 'date',
            'allow_quote_fallback' => 'boolean',
            'has_gaps' => 'boolean',
            'threshold_pct' => DecimalString::class,
            'total_cost' => DecimalString::class,
            'per_unit_cost' => DecimalString::class,
            'calculated_unit_cost' => DecimalString::class,
            'variance_amount' => DecimalString::class,
            'variance_pct' => DecimalString::class,
            'variance_direction' => CostVarianceDirection::class,
            'input' => 'array',
            'report' => 'array',
            'context' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ProductionBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class, 'production_batch_id');
    }

    /** @return BelongsTo<Formula, $this> */
    public function formula(): BelongsTo
    {
        return $this->belongsTo(Formula::class);
    }

    /** @return BelongsTo<User, $this> */
    public function computer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'computed_by');
    }
}
