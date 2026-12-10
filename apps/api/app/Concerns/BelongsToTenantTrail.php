<?php

namespace App\Concerns;

use App\Support\Tenancy\TrailTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * U-04: tenancy for an append-only trail table whose rows always carry a tenant (tenant_id NOT NULL, no shared rows): the audit log, the account trail, the terms and
 * assistant consent records, the data-quality decisions. It is BelongsToTenant (scope on every read, writes refused across tenants) with one rule for a new row that
 * does not say its tenant: the tenant of the account it names in `user_id`, else the signed-in tenant, else the Default tenant (see TrailTenant). A writer that knows the
 * tenant better (the audit trail knows the row it is about) passes tenant_id itself.
 *
 * @mixin Model
 */
trait BelongsToTenantTrail
{
    use BelongsToTenant;

    protected function tenantOfNewRow(): ?string
    {
        $trail = app(TrailTenant::class);

        return $trail->ofUser($this->getAttribute('user_id')) ?? $trail->fallback();
    }
}
