<?php

namespace App\Actions\Account;

use App\Actions\Users\RecordUserAccessEventAction;
use App\Enums\UserEventType;
use App\Models\User;

/** Turns the second factor off and forgets the secret and the recovery codes. The caller has already checked the password or a code. */
final class DisableTwoFactorAction
{
    public function __construct(private readonly RecordUserAccessEventAction $record) {}

    public function __invoke(User $user, ?string $ip = null): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        ($this->record)($user, UserEventType::TwoFactorDisabled, $user, ip: $ip);
    }
}
