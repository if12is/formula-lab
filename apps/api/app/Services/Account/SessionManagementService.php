<?php

namespace App\Services\Account;

use App\Actions\Account\ListUserSessionsAction;
use App\Actions\Account\RevokeOtherSessionsAction;
use App\Actions\Account\RevokeUserSessionAction;
use App\Exceptions\Domain\AccessException;
use App\Models\User;

/** The account's own browser sessions (U-08): see them, end one, end all the others. The current session is never ended from here (that is signing out). */
final class SessionManagementService
{
    public function __construct(
        private readonly ListUserSessionsAction $list,
        private readonly RevokeUserSessionAction $revoke,
        private readonly RevokeOtherSessionsAction $revokeOthers,
    ) {}

    /** @return list<array{id: string, current: bool, browser: ?string, system: ?string, ip: ?string, last_active_at: string}> */
    public function list(User $user, string $currentSessionId): array
    {
        return ($this->list)($user, $currentSessionId);
    }

    /** @throws AccessException */
    public function revoke(User $user, string $sessionId, string $currentSessionId, ?string $ip): void
    {
        ($this->revoke)($user, $sessionId, $currentSessionId, $ip);
    }

    public function revokeOthers(User $user, string $currentSessionId, ?string $ip): int
    {
        return ($this->revokeOthers)($user, $currentSessionId, $ip);
    }
}
