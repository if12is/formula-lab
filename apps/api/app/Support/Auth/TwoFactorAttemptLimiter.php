<?php

namespace App\Support\Auth;

use App\Exceptions\Domain\AccessException;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * U-08: the attempt budget for every place a one-time code or the password is asked a second time (the sign-in code step, confirming the setup,
 * turning it off). One counter per account and one per IP, so neither a stolen password nor a rotating account list gets unlimited guesses at six digits.
 */
final class TwoFactorAttemptLimiter
{
    /** @throws AccessException */
    public function assertAllowed(User $user, ?string $ip): void
    {
        foreach ($this->keys($user, $ip) as $key) {
            if (RateLimiter::tooManyAttempts($key, (int) config('rbac.two_factor.max_attempts'))) {
                throw AccessException::throttled(RateLimiter::availableIn($key));
            }
        }
    }

    public function hit(User $user, ?string $ip): void
    {
        foreach ($this->keys($user, $ip) as $key) {
            RateLimiter::hit($key, (int) config('rbac.two_factor.decay_seconds'));
        }
    }

    public function clear(User $user, ?string $ip): void
    {
        foreach ($this->keys($user, $ip) as $key) {
            RateLimiter::clear($key);
        }
    }

    /** @return list<string> */
    private function keys(User $user, ?string $ip): array
    {
        return ['two-factor|user|'.$user->getKey(), 'two-factor|ip|'.($ip ?? 'unknown')];
    }
}
