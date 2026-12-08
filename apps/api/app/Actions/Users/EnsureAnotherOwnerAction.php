<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Exceptions\Domain\AccessException;
use App\Models\User;

/**
 * The rule that the last active owner can be neither demoted nor disabled. Call it inside the transaction that makes the change: it locks the owner
 * rows, so two owners demoting each other at the same moment cannot both pass.
 */
final class EnsureAnotherOwnerAction
{
    /** @throws AccessException When $user is the only active owner. */
    public function __invoke(User $user): void
    {
        if ($user->roleEnum() !== Role::Owner || $user->isDisabled()) {
            return;
        }

        $others = User::query()
            ->where('tenant_id', $user->getAttribute('tenant_id'))
            ->where('role', Role::Owner->value)
            ->whereNull('disabled_at')
            ->whereKeyNot($user->getKey())
            ->lockForUpdate()
            ->get(['id']);

        if ($others->isEmpty()) {
            throw AccessException::lastOwner();
        }
    }
}
