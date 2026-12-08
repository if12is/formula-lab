<?php

namespace App\Actions\Account;

use App\Actions\Users\RecordUserAccessEventAction;
use App\Enums\UserEventType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Ends every session of the account except the one making the request. Returns how many ended. */
final class RevokeOtherSessionsAction
{
    public function __construct(private readonly RecordUserAccessEventAction $record) {}

    public function __invoke(User $user, string $currentSessionId, ?string $ip = null): int
    {
        $count = DB::table('sessions')->where('user_id', $user->getKey())->where('id', '!=', $currentSessionId)->delete();

        if ($count > 0) {
            ($this->record)($user, UserEventType::OtherSessionsRevoked, $user, after: ['count' => $count], ip: $ip);
        }

        return $count;
    }
}
