<?php

namespace App\Models;

use App\Concerns\BelongsToTenantThrough;
use App\Enums\Confidence;
use App\Enums\Quality\DataQualityCalc;
use App\Enums\Quality\UsageStatus;
use App\Enums\Quality\UsageValueKind;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\DataQualityUseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** X-01: one value a real calculation read (or needed and did not find), with the level it carried. Append-only. */
class DataQualityUse extends Model
{
    /** @use HasFactory<DataQualityUseFactory> */
    use BelongsToTenantThrough, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'run_id', 'calc', 'family', 'formula_id', 'subject_label', 'value_kind', 'entity_label', 'property', 'source_title', 'confidence', 'status', 'reason', 'fix_url',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('data_quality_uses'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('data_quality_uses'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'calc' => DataQualityCalc::class,
            'value_kind' => UsageValueKind::class,
            'confidence' => Confidence::class,
            'status' => UsageStatus::class,
        ];
    }

    /** @return BelongsTo<DataQualityRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(DataQualityRun::class, 'run_id');
    }

    /** @return BelongsTo<Formula, $this> */
    public function formula(): BelongsTo
    {
        return $this->belongsTo(Formula::class);
    }

    /** @return array{0: string, 1: class-string<Model>} A child row belongs to the tenant of its parent (U-04). */
    public static function tenantParent(): array
    {
        return ['run_id', DataQualityRun::class];
    }
}
