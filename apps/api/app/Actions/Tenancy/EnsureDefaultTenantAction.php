<?php

namespace App\Actions\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;

/**
 * The tenant that owns what is being created now (U-04): the signed-in account's tenant; with nobody signed in (a command, a seeder, a machine endpoint),
 * the Default tenant, created on first use. Every service that used to write "the Default tenant" calls this and so follows the account without a change.
 */
final class EnsureDefaultTenantAction
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function __invoke(): Tenant
    {
        $id = $this->current->id();
        if ($id !== null) {
            return Tenant::query()->findOrFail($id);
        }

        return Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
    }
}
