<?php

namespace App\Support\Tenancy;

use App\Concerns\BelongsToTenantThrough;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * U-04: which tenant an append-only trail row (audit_log, the account trail, terms and assistant consent records, data-quality decisions) belongs to. One place answers it:
 * the tenant of the row the entry is about (its own tenant_id, or its parent's for a child table), else the tenant of the account concerned, else the signed-in tenant,
 * else the Default (platform) tenant, which is what an install's own tasks (artisan, queue, seeders) are.
 */
final class TrailTenant
{
    public function __construct(private readonly CurrentTenant $current) {}

    /** The tenant that owns a row of a tenant-narrowed table: its own tenant_id, or the one of its parent row (followed up the chain); null for a shared catalogue row. */
    public function ofRow(Model $row): ?string
    {
        $own = $row->getAttribute('tenant_id');
        if (is_string($own) && $own !== '') {
            return $own;
        }
        if (! in_array(BelongsToTenantThrough::class, class_uses_recursive($row), true)) {
            return null;
        }

        [$foreignKey, $parentClass] = $row::tenantParent();
        $parentId = $row->getAttribute($foreignKey);
        if ($parentId === null) {
            return null;
        }
        $parent = $parentClass::withoutGlobalScopes()->find($parentId);

        return $parent === null ? null : $this->ofRow($parent);
    }

    /** The tenant of an account, or null when there is none (or it is not named). */
    public function ofUser(int|string|null $userId): ?string
    {
        if ($userId === null || $userId === '') {
            return null;
        }
        $tenant = User::query()->whereKey($userId)->value('tenant_id');

        return is_string($tenant) && $tenant !== '' ? $tenant : null;
    }

    /** The signed-in tenant, or (nobody signed in) the Default tenant, created on first use: the owner of whatever the install does by itself. */
    public function fallback(): string
    {
        return $this->current->id() ?? (string) Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')])->getKey();
    }

    /** The tenant a trail entry about $row takes. */
    public function forRow(Model $row): string
    {
        return $this->ofRow($row) ?? $this->fallback();
    }
}
