<?php

namespace App\Services\Users;

use App\Actions\Account\VerifyTwoFactorCodeAction;
use App\Actions\Users\RecordUserAccessEventAction;
use App\Enums\UserEventType;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use App\Support\Auth\TwoFactorAttemptLimiter;
use App\Support\Auth\TwoFactorPendingSignIn;
use Illuminate\Http\Request;

/**
 * The second step of sign-in (U-08): the code (or a recovery code) of an account that passed the password step. Throttled per account and per IP;
 * a wrong code is recorded in the append-only trail; the browser is signed in, with a fresh session id, only when the code is right.
 */
final class TwoFactorChallengeService
{
    public function __construct(
        private readonly TwoFactorPendingSignIn $pending,
        private readonly VerifyTwoFactorCodeAction $verify,
        private readonly TwoFactorAttemptLimiter $limiter,
        private readonly SignInService $signIn,
        private readonly RecordUserAccessEventAction $record,
    ) {}

    public function isPending(Request $request): bool
    {
        return $this->pending->current($request) !== null;
    }

    /** The account that owes the code, for the screen to name (never its secret). */
    public function pendingUser(Request $request): ?User
    {
        return $this->pending->current($request)['user'] ?? null;
    }

    /** @throws AccessException */
    public function complete(Request $request, string $input): User
    {
        $pending = $this->pending->current($request);
        if ($pending === null) {
            throw AccessException::twoFactorExpired();
        }

        $user = $pending['user'];
        $ip = $request->ip();
        $this->limiter->assertAllowed($user, $ip);

        if (($this->verify)($user, $input, $ip) === null) {
            $this->limiter->hit($user, $ip);
            ($this->record)($user, UserEventType::TwoFactorFailed, $user, ip: $ip);
            // A hit that used the last try answers with the lockout at once.
            $this->limiter->assertAllowed($user, $ip);

            throw AccessException::invalidTwoFactorCode();
        }

        $this->limiter->clear($user, $ip);
        $this->pending->forget($request);
        $this->signIn->completeSignIn($request, $user, $pending['remember']);

        return $user;
    }

    /** Gives up on the pending sign-in (the "start over" link). */
    public function cancel(Request $request): void
    {
        $this->pending->forget($request);
    }
}
