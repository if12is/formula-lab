<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Enums\UserEventType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Creates an account with a role. The role is set here and in ChangeUserRoleAction only (it is not mass assignable). */
final class CreateUserAction
{
    public function __construct(private readonly RecordUserAccessEventAction $record) {}

    public function __invoke(string $name, string $email, string $password, Role $role, ?User $actor = null): User
    {
        return DB::transaction(function () use ($name, $email, $password, $role, $actor): User {
            $user = new User(['name' => $name, 'email' => mb_strtolower(trim($email)), 'password' => $password]);
            $user->forceFill(['role' => $role->value, 'email_verified_at' => now()])->save();

            ($this->record)($user, UserEventType::Created, $actor, after: ['role' => $role->value]);

            return $user;
        });
    }
}
