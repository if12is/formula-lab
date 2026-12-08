<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * An account (U-01). `role` is never mass assignable: only the account actions set it (CreateUserAction, ChangeUserRoleAction, the owner command),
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
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'disabled_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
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
}
