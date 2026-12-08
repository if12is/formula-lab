<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Enums\UserEventType;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Changes an account's role and records who did it and why. The last active owner cannot be demoted. */
final class ChangeUserRoleAction
{
    public function __construct(private readonly EnsureAnotherOwnerAction $ensureAnotherOwner, private readonly RecordUserAccessEventAction $record) {}

    /** @throws AccessException */
    public function __invoke(User $user, Role $role, User $actor, ?string $reason = null): User
    {
        return DB::transaction(function () use ($user, $role, $actor, $reason): User {
            $user->refresh();
            $before = $user->roleEnum();
            if ($before === $role) {
                return $user;
            }
            if ($role !== Role::Owner) {
                ($this->ensureAnotherOwner)($user);
            }

            $user->forceFill(['role' => $role->value])->save();
            ($this->record)($user, UserEventType::RoleChanged, $actor, ['role' => $before?->value], ['role' => $role->value], $reason);

            return $user;
        });
    }
}
