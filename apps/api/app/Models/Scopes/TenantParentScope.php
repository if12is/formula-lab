<?php

namespace App\Models\Scopes;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * U-04: a child table with no tenant_id of its own (a formula's versions and lines, a batch's lines) is narrowed through its parent: only rows whose parent the
 * signed-in tenant can see. The parent's own scope applies inside the sub-select, so a chain (line -> version -> formula) narrows all the way up.
 */
final class TenantParentScope implements Scope
{
    /**
     * @param  class-string<Model>  $parent
     */
    public function __construct(private readonly string $foreignKey, private readonly string $parent) {}

    public function apply(Builder $builder, Model $model): void
    {
        if (app(CurrentTenant::class)->id() === null) {
            return;
        }

        $parent = new $this->parent;
        $builder->whereIn($model->qualifyColumn($this->foreignKey), $this->parent::query()->select($parent->getQualifiedKeyName()));
    }
}
