<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Enums\ReferenceData\IfraLimitKind;
use Database\Factories\IfraStandardLimitFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one IFRA standard says for one product category: a limit in % of the finished product, or one of the words the standard uses instead. */
class IfraStandardLimit extends Model
{
    /** @use HasFactory<IfraStandardLimitFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['ifra_standard_id', 'category_code', 'kind', 'limit_percent', 'raw_text'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => IfraLimitKind::class, 'limit_percent' => DecimalString::class];
    }

    /** @return BelongsTo<IfraStandard, $this> */
    public function standard(): BelongsTo
    {
        return $this->belongsTo(IfraStandard::class, 'ifra_standard_id');
    }
}
