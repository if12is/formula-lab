<?php

namespace App\Models\Scopes;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * U-04: every query on a tenant-owned table is narrowed to the signed-in account's tenant. A model whose rows may belong to no tenant (the shared catalogue)
 * also keeps those rows visible. With no signed-in account nothing is narrowed (see CurrentTenant).
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = app(CurrentTenant::class)->id();
        if ($tenantId === null) {
            return;
        }

        $column = $model->qualifyColumn('tenant_id');
        if (method_exists($model, 'tenantRowsMayBeShared') && $model->tenantRowsMayBeShared()) {
            $builder->where(fn (Builder $query) => $query->where($column, $tenantId)->orWhereNull($column));

            return;
        }

        $builder->where($column, $tenantId);
    }
}
