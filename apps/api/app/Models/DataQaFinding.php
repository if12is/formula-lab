<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Database\Factories\DataQaFindingFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One conflict the engine found in stored material data (P-06): derived and rewritten by every scan; the decision on it lives in DataQaDecision. */
class DataQaFinding extends Model
{
    /** @use HasFactory<DataQaFindingFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'trade_material_id', 'check', 'severity', 'property', 'fingerprint', 'facts', 'refs', 'fix', 'first_seen_at', 'last_seen_at', 'resolved_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'facts' => 'array',
            'refs' => 'array',
            'fix' => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TradeMaterial, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(TradeMaterial::class, 'trade_material_id');
    }

    /** @return HasOne<DataQaDecision, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(DataQaDecision::class, 'fingerprint', 'fingerprint');
    }

    /** Rows with no tenant are the shared catalogue every tenant reads (U-04); a tenant's own rows carry its id. */
    public function tenantRowsMayBeShared(): bool
    {
        return true;
    }
}
