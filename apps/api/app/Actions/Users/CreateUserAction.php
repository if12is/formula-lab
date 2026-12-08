<?php

namespace App\Actions\Users;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Role;
use App\Enums\UserEventType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Creates an account with a role. The role is set here and in ChangeUserRoleAction only (it is not mass assignable). */
final class CreateUserAction
{
    public function __construct(private readonly RecordUserAccessEventAction $record, private readonly EnsureDefaultTenantAction $tenant) {}

    /** The new account joins the tenant of the owner who creates it (U-04); the server command, which has no actor, uses the Default tenant. */
    public function __invoke(string $name, string $email, string $password, Role $role, ?User $actor = null): User
    {
        $tenantId = $actor?->getAttribute('tenant_id') ?? ($this->tenant)()->getKey();

        return DB::transaction(function () use ($name, $email, $password, $role, $actor, $tenantId): User {
            $user = new User(['name' => $name, 'email' => mb_strtolower(trim($email)), 'password' => $password]);
            $user->forceFill(['role' => $role->value, 'tenant_id' => $tenantId, 'email_verified_at' => now()])->save();

            ($this->record)($user, UserEventType::Created, $actor, after: ['role' => $role->value]);

            return $user;
        });
    }
}
