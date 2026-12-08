<?php

namespace App\Services\Users;

use App\Actions\Users\RecordUserAccessEventAction;
use App\Actions\Users\VerifyCredentialsAction;
use App\Enums\UserEventType;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use App\Support\Auth\TwoFactorPendingSignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sign in and out of the browser session (U-01). Throttled per address + IP and per IP; an unknown address and a wrong password give the same
 * answer; the session id is regenerated on sign-in (no session fixation) and the session is invalidated on sign-out.
 */
final class SignInService
{
    public function __construct(
        private readonly VerifyCredentialsAction $verify,
        private readonly RecordUserAccessEventAction $record,
        private readonly TwoFactorPendingSignIn $challenge,
    ) {}

    /**
     * Checks the password. An account with the second factor on is not signed in yet: the browser session holds who passed the password step
     * (TwoFactorChallengeService) and the answer says the code is still needed.
     *
     * @throws AccessException
     */
    public function signIn(Request $request, string $email, string $password, bool $remember): SignInOutcome
    {
        $keys = $this->throttleKeys($email, (string) $request->ip());
        $this->assertNotThrottled($keys);

        $user = ($this->verify)($email, $password);
        if ($user === null) {
            foreach ($keys as $key => $decay) {
                RateLimiter::hit($key, $decay);
            }

            // A hit that reached the limit answers with the lockout at once, not on the next try.
            $this->assertNotThrottled($keys);

            throw AccessException::invalidCredentials();
        }
        if ($user->isDisabled()) {
            throw AccessException::disabled();
        }

        foreach (array_keys($keys) as $key) {
            RateLimiter::clear($key);
        }

        if ($user->hasTwoFactorEnabled()) {
            $this->challenge->begin($request, $user, $remember);

            return SignInOutcome::TwoFactorRequired;
        }

        $this->completeSignIn($request, $user, $remember);

        return SignInOutcome::SignedIn;
    }

    /** The one place an account becomes signed in: after the password, or after the password and the second factor. */
    public function completeSignIn(Request $request, User $user, bool $remember): void
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        ($this->record)($user, UserEventType::SignedIn, $user, ip: $request->ip());
    }

    public function signOut(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    /**
     * @param  array<string, int>  $keys
     *
     * @throws AccessException
     */
    private function assertNotThrottled(array $keys): void
    {
        foreach (array_keys($keys) as $key) {
            $limit = str_starts_with($key, 'login-ip|') ? (int) config('rbac.login.max_attempts_per_ip') : (int) config('rbac.login.max_attempts');
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw AccessException::throttled(RateLimiter::availableIn($key));
            }
        }
    }

    /** @return array<string, int> Limiter key => decay seconds. */
    private function throttleKeys(string $email, string $ip): array
    {
        $decay = (int) config('rbac.login.decay_seconds');

        return [
            'login|'.Str::transliterate(Str::lower(trim($email)).'|'.$ip) => $decay,
            'login-ip|'.$ip => $decay,
        ];
    }
}
