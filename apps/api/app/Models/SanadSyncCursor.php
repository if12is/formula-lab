<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Where the last incremental pull of one Sanad feed (supplier, purchase) of a tenant left off. Bookkeeping only. */
class SanadSyncCursor extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'entity', 'cursor', 'updated_since', 'last_synced_at', 'last_status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'updated_since' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }
}
