<?php

namespace App\Actions\Account;

use App\Actions\Users\RecordUserAccessEventAction;
use App\Enums\Auth\TwoFactorMethod;
use App\Enums\UserEventType;
use App\Models\User;
use App\Support\Auth\RecoveryCodeFormat;
use App\Support\Auth\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Checks what a person typed against the account's second factor: the six-digit code (each time step works once, so a code seen over a shoulder cannot be
 * replayed) or one of the unused recovery codes (which is consumed). Returns what proved it, or null.
 */
final class VerifyTwoFactorCodeAction
{
    public function __construct(private readonly RecordUserAccessEventAction $record) {}

    public function __invoke(User $user, string $input, ?string $ip = null): ?TwoFactorMethod
    {
        $secret = $user->getAttribute('two_factor_secret');
        if (! $user->hasTwoFactorEnabled() || ! is_string($secret)) {
            return null;
        }

        $step = Totp::matchingCounter($secret, $input, time(), (int) config('rbac.two_factor.window_steps'), (int) config('rbac.two_factor.digits'), (int) config('rbac.two_factor.period_seconds'));
        if ($step !== null) {
            return $this->acceptStep($user, $step) ? TwoFactorMethod::Totp : null;
        }

        return $this->consumeRecoveryCode($user, $input, $ip) ? TwoFactorMethod::RecoveryCode : null;
    }

    /** Only a step newer than the last accepted one counts; the update is conditional, so two requests with the same code cannot both pass. */
    private function acceptStep(User $user, int $step): bool
    {
        $changed = DB::table('users')
            ->where('id', $user->getKey())
            ->where(fn ($query) => $query->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]);

        return $changed === 1;
    }

    private function consumeRecoveryCode(User $user, string $input, ?string $ip): bool
    {
        $normalised = RecoveryCodeFormat::normalise($input);
        if ($normalised === '') {
            return false;
        }

        return DB::transaction(function () use ($user, $normalised, $ip): bool {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $hashes = $locked?->getAttribute('two_factor_recovery_codes');
            if ($locked === null || ! is_array($hashes)) {
                return false;
            }

            foreach ($hashes as $index => $hash) {
                if (is_string($hash) && Hash::check($normalised, $hash)) {
                    unset($hashes[$index]);
                    $locked->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();
                    ($this->record)($locked, UserEventType::RecoveryCodeUsed, $locked, after: ['remaining' => count($hashes)], ip: $ip);
                    $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->syncOriginal();

                    return true;
                }
            }

            return false;
        });
    }
}
