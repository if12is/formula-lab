<?php

namespace App\Concerns;

use App\Exceptions\Domain\TenantIsolationException;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * U-04: the one mechanism of the shared-database tenancy for a table that has its own `tenant_id`.
 *
 *  - reads: the global TenantScope narrows every query to the signed-in account's tenant;
 *  - creates: a row made while someone is signed in that does not say its tenant_id is stamped with theirs (an explicit tenant_id, null included, is kept as given, so
 *    seeders, the install's own tasks and deliberately shared rows write what they say);
 *  - writes: a row of another tenant, a row that was moved to another tenant, and (for a shared catalogue table) a shared row changed by a tenant that is not
 *    the platform tenant are refused with TenantIsolationException.
 *
 * A table where tenant_id is nullable and NULL means "shared catalogue row, readable by every tenant" overrides tenantRowsMayBeShared() to return true.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            // An explicit tenant_id (even null: a deliberately shared row) is kept as given; only a row that does not say takes the signed-in tenant.
            if (! array_key_exists('tenant_id', $model->getAttributes())) {
                $tenant = $model->tenantOfNewRow();
                if ($tenant !== null) {
                    $model->setAttribute('tenant_id', $tenant);
                }
            }
        });

        static::updating(function (Model $model): void {
            $model->guardTenantWrite();
        });

        static::deleting(function (Model $model): void {
            $model->guardTenantWrite();
        });
    }

    /** True when a row with no tenant is a shared catalogue row that every tenant reads. */
    public function tenantRowsMayBeShared(): bool
    {
        return false;
    }

    /** The tenant a new row that does not name one takes: the signed-in account's. A trail table (BelongsToTenantTrail) answers with a fallback instead of null. */
    protected function tenantOfNewRow(): ?string
    {
        return app(CurrentTenant::class)->id();
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @throws TenantIsolationException */
    protected function guardTenantWrite(): void
    {
        $current = app(CurrentTenant::class)->id();
        if ($current === null) {
            return;
        }

        $owner = $this->getOriginal('tenant_id');
        if ($owner !== null && $this->isDirty('tenant_id')) {
            throw TenantIsolationException::moveRow($this->getTable());
        }
        if ($owner === null) {
            // A row of the shared catalogue: read by all, changed only by the platform tenant (and never given an owner by a tenant that is not the platform).
            if (! app(CurrentTenant::class)->isPlatform($current)) {
                throw TenantIsolationException::sharedRow($this->getTable());
            }

            return;
        }
        if ($owner !== $current) {
            throw TenantIsolationException::foreignRow($this->getTable());
        }
    }
}
