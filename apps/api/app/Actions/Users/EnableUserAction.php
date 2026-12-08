<?php

namespace App\Actions\Users;

use App\Enums\UserEventType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Enables a disabled account again. */
final class EnableUserAction
{
    public function __construct(private readonly RecordUserAccessEventAction $record) {}

    public function __invoke(User $user, User $actor): User
    {
        return DB::transaction(function () use ($user, $actor): User {
            $user->refresh();
            if (! $user->isDisabled()) {
                return $user;
            }

            $user->forceFill(['disabled_at' => null])->save();
            ($this->record)($user, UserEventType::Enabled, $actor);

            return $user;
        });
    }
}
