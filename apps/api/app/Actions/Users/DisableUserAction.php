<?php

namespace App\Actions\Users;

use App\Enums\UserEventType;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Disables an account: it can no longer sign in and a session it holds is ended on its next request. Never deleted (append-only records point at it). The last active owner cannot be disabled. */
final class DisableUserAction
{
    public function __construct(private readonly EnsureAnotherOwnerAction $ensureAnotherOwner, private readonly RecordUserAccessEventAction $record) {}

    /** @throws AccessException */
    public function __invoke(User $user, User $actor, ?string $reason = null): User
    {
        return DB::transaction(function () use ($user, $actor, $reason): User {
            $user->refresh();
            if ($user->isDisabled()) {
                return $user;
            }
            ($this->ensureAnotherOwner)($user);

            $user->forceFill(['disabled_at' => now(), 'remember_token' => null])->save();
            ($this->record)($user, UserEventType::Disabled, $actor, reason: $reason);

            return $user;
        });
    }
}
