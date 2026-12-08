<?php

namespace App\Actions\Account;

use App\Actions\Users\RecordUserAccessEventAction;
use App\Enums\UserEventType;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Ends one of the account's other sessions (never the current one, and never another account's). */
final class RevokeUserSessionAction
{
    public function __construct(private readonly RecordUserAccessEventAction $record) {}

    /** @throws AccessException When the id is not another session of this account. */
    public function __invoke(User $user, string $sessionId, string $currentSessionId, ?string $ip = null): void
    {
        $deleted = $sessionId === $currentSessionId ? 0 : DB::table('sessions')->where('id', $sessionId)->where('user_id', $user->getKey())->delete();
        if ($deleted === 0) {
            throw AccessException::sessionNotFound();
        }

        ($this->record)($user, UserEventType::SessionRevoked, $user, ip: $ip);
    }
}
