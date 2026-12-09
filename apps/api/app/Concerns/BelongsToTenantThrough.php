<?php

namespace App\Concerns;

use App\Exceptions\Domain\TenantIsolationException;
use App\Models\Scopes\TenantParentScope;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * U-04: tenancy for a child table that has no tenant_id: it belongs to the tenant of its parent row. Reads are narrowed to children of parents the signed-in
 * tenant can see (TenantParentScope), and a child cannot be created under a parent that tenant cannot see. The model says which column points at which parent.
 *
 * @mixin Model
 */
trait BelongsToTenantThrough
{
    /**
     * The column that points at the parent and the parent's model class.
     *
     * @return array{0: string, 1: class-string<Model>}
     */
    abstract public static function tenantParent(): array;

    public static function bootBelongsToTenantThrough(): void
    {
        static::addGlobalScope(new TenantParentScope(...static::tenantParent()));

        static::creating(function (Model $model): void {
            if (app(CurrentTenant::class)->id() === null) {
                return;
            }

            [$foreignKey, $parent] = $model::tenantParent();
            $parentId = $model->getAttribute($foreignKey);
            if ($parentId !== null && ! $parent::query()->whereKey($parentId)->exists()) {
                throw TenantIsolationException::foreignRow($model->getTable());
            }
            $model->guardSharedParentWrite($parentId);
        });

        static::updating(function (Model $model): void {
            [$foreignKey] = $model::tenantParent();
            $model->guardSharedParentWrite($model->getOriginal($foreignKey));
            if ($model->isDirty($foreignKey)) {
                $model->guardSharedParentWrite($model->getAttribute($foreignKey));
            }
        });

        static::deleting(function (Model $model): void {
            [$foreignKey] = $model::tenantParent();
            $model->guardSharedParentWrite($model->getAttribute($foreignKey));
        });
    }

    /**
     * U-06: a child of a shared catalogue row (a composition of a shared material, a rule of a shared rule set) is part of that row: a tenant that is not the platform tenant
     * reads it and never writes it, exactly as for the parent itself. A parent the tenant cannot see at all is a foreign row.
     *
     * @throws TenantIsolationException
     */
    protected function guardSharedParentWrite(mixed $parentId): void
    {
        $current = app(CurrentTenant::class)->id();
        if ($current === null || $parentId === null) {
            return;
        }

        [, $parentClass] = static::tenantParent();
        $parent = $parentClass::query()->find($parentId);
        if ($parent === null) {
            throw TenantIsolationException::foreignRow($this->getTable());
        }
        if (method_exists($parent, 'tenantRowsMayBeShared') && $parent->getAttribute('tenant_id') === null && $parent->tenantRowsMayBeShared() && ! app(CurrentTenant::class)->isPlatform($current)) {
            throw TenantIsolationException::sharedRow($this->getTable());
        }
    }
}
