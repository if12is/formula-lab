<?php

namespace App\Actions\Users;

use App\Enums\UserEventType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Sets a new password (hashed by the model cast), forgets the remember-me token and records it. Used by the server command; the password is never logged. */
final class SetUserPasswordAction
{
    public function __construct(private readonly RecordUserAccessEventAction $record) {}

    public function __invoke(User $user, string $password, ?User $actor = null): User
    {
        return DB::transaction(function () use ($user, $password, $actor): User {
            $user->forceFill(['password' => $password, 'remember_token' => null])->save();
            ($this->record)($user, UserEventType::PasswordChanged, $actor);

            return $user;
        });
    }
}
