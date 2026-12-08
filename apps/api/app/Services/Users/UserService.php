<?php

namespace App\Services\Users;

use App\Actions\Users\ChangeUserRoleAction;
use App\Actions\Users\CreateUserAction;
use App\Actions\Users\DisableUserAction;
use App\Actions\Users\EnableUserAction;
use App\Enums\Role;
use App\Exceptions\Domain\AccessException;
use App\Models\User;

/** The one write path of accounts from the Users screen (U-01): create, change role, disable, enable. Every change is recorded in user_access_events. */
final class UserService
{
    public function __construct(
        private readonly CreateUserAction $create,
        private readonly ChangeUserRoleAction $changeRole,
        private readonly DisableUserAction $disable,
        private readonly EnableUserAction $enable,
    ) {}

    public function create(string $name, string $email, string $password, Role $role, User $actor): User
    {
        return ($this->create)($name, $email, $password, $role, $actor);
    }

    /** @throws AccessException When it would leave no active owner. */
    public function changeRole(User $user, Role $role, User $actor, ?string $reason): User
    {
        return ($this->changeRole)($user, $role, $actor, $reason);
    }

    /** @throws AccessException When it would leave no active owner. */
    public function disable(User $user, User $actor, ?string $reason): User
    {
        return ($this->disable)($user, $actor, $reason);
    }

    public function enable(User $user, User $actor): User
    {
        return ($this->enable)($user, $actor);
    }
}
