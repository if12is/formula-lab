<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One pointer in the change feed of the desktop sync (table, record, op), written by a database trigger; the row is read again when pulled. Never written by PHP except for a resolution. */
class SyncChange extends Model
{
    protected $primaryKey = 'seq';

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'kind', 'table_name', 'record_id', 'op', 'device_id', 'decision_id'];
}
