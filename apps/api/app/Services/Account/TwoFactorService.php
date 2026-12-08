<?php

namespace App\Services\Account;

use App\Actions\Account\BeginTwoFactorSetupAction;
use App\Actions\Account\ConfirmTwoFactorSetupAction;
use App\Actions\Account\DisableTwoFactorAction;
use App\Actions\Account\GenerateRecoveryCodesAction;
use App\Actions\Account\VerifyTwoFactorCodeAction;
use App\Actions\Users\RecordUserAccessEventAction;
use App\Enums\UserEventType;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use App\Support\Auth\Totp;
use App\Support\Auth\TwoFactorAttemptLimiter;
use Illuminate\Support\Facades\Hash;

/**
 * The account owner's own second-factor settings (U-08): set up (secret, then a confirming code), recovery codes, turn off. Off by default for every
 * account (owner decision 2026-12-07). Every step that guesses a code or a password shares one attempt budget.
 */
final class TwoFactorService
{
    public function __construct(
        private readonly BeginTwoFactorSetupAction $begin,
        private readonly ConfirmTwoFactorSetupAction $confirm,
        private readonly DisableTwoFactorAction $disable,
        private readonly GenerateRecoveryCodesAction $generateRecoveryCodes,
        private readonly VerifyTwoFactorCodeAction $verify,
        private readonly RecordUserAccessEventAction $record,
        private readonly TwoFactorAttemptLimiter $limiter,
    ) {}

    /**
     * What the setup card shows: nothing when it is on or not started, otherwise the pending secret and the link an authenticator app reads from the QR code.
     *
     * @return array{secret: string, uri: string}|null
     */
    public function pendingSetup(User $user): ?array
    {
        $secret = $user->getAttribute('two_factor_secret');
        if ($user->hasTwoFactorEnabled() || ! is_string($secret)) {
            return null;
        }

        return ['secret' => $secret, 'uri' => $this->uri($user, $secret)];
    }

    /** @throws AccessException */
    public function begin(User $user): void
    {
        ($this->begin)($user);
    }

    /** Drops a secret that was never confirmed. A confirmed second factor is only turned off through disable(). */
    public function cancelSetup(User $user): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        }
    }

    /**
     * @return list<string> The recovery codes, to be shown once.
     *
     * @throws AccessException
     */
    public function confirm(User $user, string $code, ?string $ip): array
    {
        $this->limiter->assertAllowed($user, $ip);

        try {
            $codes = ($this->confirm)($user, $code, $ip);
        } catch (AccessException $exception) {
            if ($exception->reason === 'two_factor_invalid_code') {
                $this->limiter->hit($user, $ip);
            }

            throw $exception;
        }

        $this->limiter->clear($user, $ip);

        return $codes;
    }

    /**
     * Turning it off asks for the password OR a current code (an authenticator code or an unused recovery code): the two ways a person can prove it is them.
     *
     * @throws AccessException
     */
    public function disable(User $user, ?string $password, ?string $code, ?string $ip): void
    {
        $this->assertEnabled($user);
        $this->limiter->assertAllowed($user, $ip);

        $proved = ($password !== null && $password !== '' && Hash::check($password, (string) $user->getAuthPassword()))
            || ($code !== null && $code !== '' && ($this->verify)($user, $code, $ip) !== null);
        if (! $proved) {
            $this->limiter->hit($user, $ip);

            throw ($password !== null && $password !== '') ? AccessException::wrongPassword() : AccessException::invalidTwoFactorCode();
        }

        $this->limiter->clear($user, $ip);
        ($this->disable)($user, $ip);
    }

    /**
     * New recovery codes replace the old ones; asks for the password.
     *
     * @return list<string>
     *
     * @throws AccessException
     */
    public function regenerateRecoveryCodes(User $user, string $password, ?string $ip): array
    {
        $this->assertEnabled($user);
        $this->limiter->assertAllowed($user, $ip);

        if (! Hash::check($password, (string) $user->getAuthPassword())) {
            $this->limiter->hit($user, $ip);

            throw AccessException::wrongPassword();
        }

        $this->limiter->clear($user, $ip);
        $codes = ($this->generateRecoveryCodes)($user);
        ($this->record)($user, UserEventType::RecoveryCodesRegenerated, $user, ip: $ip);

        return $codes;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        $codes = $user->getAttribute('two_factor_recovery_codes');

        return is_array($codes) ? count($codes) : 0;
    }

    /** @throws AccessException */
    private function assertEnabled(User $user): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw AccessException::twoFactorNotEnabled();
        }
    }

    private function uri(User $user, string $secret): string
    {
        return Totp::uri($secret, (string) $user->getAttribute('email'), (string) config('rbac.two_factor.issuer'), (int) config('rbac.two_factor.digits'), (int) config('rbac.two_factor.period_seconds'));
    }
}
