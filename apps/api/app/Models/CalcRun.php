<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\CalcRunFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Record of one engine calculation: hashes, engine version and the dataset it used. Append-only (also enforced by a PostgreSQL trigger). */
class CalcRun extends Model
{
    /** @use HasFactory<CalcRunFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['tenant_id', 'input_hash', 'output_hash', 'engine_version', 'dataset_version'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('calc_runs'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('calc_runs'));
    }

    /** @return BelongsTo<DatasetVersion, $this> */
    public function datasetVersion(): BelongsTo
    {
        return $this->belongsTo(DatasetVersion::class, 'dataset_version');
    }

    /** Rows with no tenant are the shared catalogue every tenant reads (U-04); a tenant's own rows carry its id. */
    public function tenantRowsMayBeShared(): bool
    {
        return true;
    }
}
