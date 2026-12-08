<?php

namespace App\Actions\Account;

use App\Exceptions\Domain\AccessException;
use App\Models\User;
use App\Support\Auth\Totp;

/** Starts (or restarts) the second-factor setup: a fresh secret, stored encrypted and pending until a correct code confirms it. Returns the secret to show once. */
final class BeginTwoFactorSetupAction
{
    /** @throws AccessException When the second factor is already on. */
    public function __invoke(User $user): string
    {
        if ($user->hasTwoFactorEnabled()) {
            throw AccessException::twoFactorAlreadyEnabled();
        }

        $secret = Totp::generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();

        return $secret;
    }
}
