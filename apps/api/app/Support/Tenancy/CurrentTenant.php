<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * U-04: the one answer to "which tenant is this request for". It is the tenant of the signed-in account (users.tenant_id), never anything the client
 * sends. With nobody signed in (an artisan command, a queue worker, a seeder, a machine endpoint that authenticates by its own means) there is no tenant
 * and the scope does not narrow: that is how the install is maintained, and `runAs()` narrows it on purpose when a task is for one tenant.
 *
 * Bound as a singleton so the "is this the platform tenant" answer is read once per process.
 */
final class CurrentTenant
{
    private bool $forced = false;

    private ?string $forcedId = null;

    /** @var array<string, bool> */
    private array $platformCache = [];

    /** The tenant id queries are narrowed to, or null when nothing narrows them. */
    public function id(): ?string
    {
        if ($this->forced) {
            return $this->forcedId;
        }

        $id = Auth::guard()->user()?->getAttribute('tenant_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * Runs the callback as one tenant (or, with null, as the unscoped install: a platform task that really spans tenants). Restores the previous state.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(?string $tenantId, Closure $callback): mixed
    {
        [$wasForced, $wasId] = [$this->forced, $this->forcedId];
        [$this->forced, $this->forcedId] = [true, $tenantId];

        try {
            return $callback();
        } finally {
            [$this->forced, $this->forcedId] = [$wasForced, $wasId];
        }
    }

    /**
     * The Default tenant is the install's own (platform) tenant: the only one allowed to change rows that belong to no tenant (the shared catalogue:
     * seeded materials, sources, rule sets). Every other tenant reads those rows and never writes them.
     */
    public function isPlatform(string $tenantId): bool
    {
        return $this->platformCache[$tenantId] ??= Tenant::query()->whereKey($tenantId)->where('name', config('formula.default_tenant_name'))->exists();
    }
}
