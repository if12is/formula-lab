<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * An account (U-01), owned by one tenant (U-04: `tenant_id`, set by CreateUserAction and the factory, never mass assignable, so no request can move an account between tenants). Not under the
 * tenant scope: the scope is resolved FROM the signed-in account, so accounts are narrowed by hand where they are listed or bound (UserListService, the `user` route binding).
 * `role` is never mass assignable: only the account actions set it (CreateUserAction, ChangeUserRoleAction, the owner command),
 * so no request can promote itself. It is stored as the role's string value and read through roleEnum(), which is null for a value that is no role.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_last_step',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'disabled_at' => 'datetime',
            'last_login_at' => 'datetime',
            // U-08: the shared secret is stored encrypted; the recovery codes are stored as hashes only.
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_recovery_codes' => 'array',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function roleEnum(): ?Role
    {
        $role = $this->getAttribute('role');

        return is_string($role) ? Role::tryFrom($role) : null;
    }

    public function hasRole(Role ...$roles): bool
    {
        $own = $this->roleEnum();

        return $own !== null && in_array($own, $roles, true);
    }

    public function isDisabled(): bool
    {
        return $this->getAttribute('disabled_at') !== null;
    }

    /** U-08: the second factor is on only after a correct code confirmed the secret; a secret still waiting for its code does not count. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->getAttribute('two_factor_secret') !== null && $this->getAttribute('two_factor_confirmed_at') !== null;
    }
}
