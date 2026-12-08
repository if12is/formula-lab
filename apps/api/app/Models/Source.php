<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $fillable = ['tenant_id', 'kind', 'title', 'url', 'license', 'retrieved_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['retrieved_at' => 'date:Y-m-d'];
    }

    /** Rows with no tenant are the shared catalogue every tenant reads (U-04); a tenant's own rows carry its id. */
    public function tenantRowsMayBeShared(): bool
    {
        return true;
    }
}
