<?php

namespace App\Actions\Account;

use App\Actions\Users\RecordUserAccessEventAction;
use App\Enums\UserEventType;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use App\Support\Auth\Totp;

/** Turns the second factor on once the account proves its authenticator app holds the pending secret; returns the recovery codes, shown once. */
final class ConfirmTwoFactorSetupAction
{
    public function __construct(
        private readonly GenerateRecoveryCodesAction $generateRecoveryCodes,
        private readonly RecordUserAccessEventAction $record,
    ) {}

    /**
     * @return list<string>
     *
     * @throws AccessException
     */
    public function __invoke(User $user, string $code, ?string $ip = null): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw AccessException::twoFactorAlreadyEnabled();
        }
        $secret = $user->getAttribute('two_factor_secret');
        if (! is_string($secret)) {
            throw AccessException::twoFactorNotStarted();
        }

        $step = Totp::matchingCounter($secret, $code, time(), (int) config('rbac.two_factor.window_steps'), (int) config('rbac.two_factor.digits'), (int) config('rbac.two_factor.period_seconds'));
        if ($step === null) {
            throw AccessException::invalidTwoFactorCode();
        }

        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        $codes = ($this->generateRecoveryCodes)($user);
        ($this->record)($user, UserEventType::TwoFactorEnabled, $user, ip: $ip);

        return $codes;
    }
}
