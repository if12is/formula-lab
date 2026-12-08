<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Exceptions\Domain\ImmutableRecordException;
use Database\Factories\CoaLotLinkFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person's decision that a certificate of analysis belongs to a Sanad purchase line (S-11): who, when and why. Append-only; the newest link of a
 * line is the one in force. Never created by the system: a lot-number match is only ever "probable" (App\Support\Coa\LotCoaSql).
 */
class CoaLotLink extends Model
{
    /** @use HasFactory<CoaLotLinkFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'sanad_purchase_line_uuid', 'coa_extraction_id', 'linked_by', 'linked_at', 'reason'];

    protected static function booted(): void
    {
        static::updating(fn () => throw ImmutableRecordException::appendOnly('coa_lot_links'));
        static::deleting(fn () => throw ImmutableRecordException::appendOnly('coa_lot_links'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['linked_at' => 'datetime'];
    }

    /** @return BelongsTo<CoaExtraction, $this> */
    public function extraction(): BelongsTo
    {
        return $this->belongsTo(CoaExtraction::class, 'coa_extraction_id');
    }

    /** @return BelongsTo<User, $this> */
    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }
}
