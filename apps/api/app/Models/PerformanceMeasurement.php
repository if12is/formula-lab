<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Concerns\BelongsToTenant;
use App\Enums\Quality\MeasurementKind;
use App\Enums\Quality\MeasurementSource;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\PerformanceMeasurementFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** W-03: one measurement (what, how much, in which unit, from which source, when). A figure that could not be measured has no value and a reason. Append-only. */
class PerformanceMeasurement extends Model
{
    /** @use HasFactory<PerformanceMeasurementFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'kind', 'formula_id', 'formula_version_id', 'production_batch_id', 'value', 'unit', 'reason', 'source_kind', 'source_ref', 'context', 'measured_at', 'recorded_by',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('performance_measurements'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('performance_measurements'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => MeasurementKind::class,
            'source_kind' => MeasurementSource::class,
            'value' => DecimalString::class,
            'context' => 'array',
            'measured_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Formula, $this> */
    public function formula(): BelongsTo
    {
        return $this->belongsTo(Formula::class);
    }

    /** @return BelongsTo<FormulaVersion, $this> */
    public function formulaVersion(): BelongsTo
    {
        return $this->belongsTo(FormulaVersion::class);
    }

    /** @return BelongsTo<ProductionBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class, 'production_batch_id');
    }
}
