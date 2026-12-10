<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** One pointer in the change feed of the desktop sync (table, record, op), written by a database trigger; the row is read again when pulled. Never written by PHP except for a resolution. A NULL tenant is a pointer to a shared catalogue row every tenant receives (U-04). */
class SyncChange extends Model
{
    use BelongsToTenant;

    protected $primaryKey = 'seq';

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'kind', 'table_name', 'record_id', 'op', 'device_id', 'decision_id'];

    public function tenantRowsMayBeShared(): bool
    {
        return true;
    }
}
