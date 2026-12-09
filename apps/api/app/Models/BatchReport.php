<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\BatchReportFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F-12: one signed batch report (the engine's document and the exact request it came from). Append-only: a reissue is a new row.
 */
class BatchReport extends Model
{
    /** @use HasFactory<BatchReportFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'production_batch_id', 'formula_id', 'formula_version_id', 'report_hash', 'input_hash', 'output_hash', 'engine_version',
        'dataset_version', 'draft', 'request', 'report', 'issued_by', 'issued_at',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('batch_reports'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('batch_reports'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['draft' => 'boolean', 'request' => 'array', 'report' => 'array', 'issued_at' => 'datetime'];
    }

    /** @return BelongsTo<ProductionBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class, 'production_batch_id');
    }

    /** @return BelongsTo<FormulaVersion, $this> */
    public function formulaVersion(): BelongsTo
    {
        return $this->belongsTo(FormulaVersion::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
