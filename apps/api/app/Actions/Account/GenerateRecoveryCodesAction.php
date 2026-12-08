<?php

namespace App\Actions\Account;

use App\Models\User;
use App\Support\Auth\RecoveryCodeFormat;
use Illuminate\Support\Facades\Hash;

/**
 * Replaces the account's recovery codes with a new set and returns the plain codes: the only time they exist in readable form. Only hashes are stored,
 * of the code without dashes and in lower case, so how it is typed does not matter.
 */
final class GenerateRecoveryCodesAction
{
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** @return list<string> Codes shaped xxxxx-xxxxx. */
    public function __invoke(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < (int) config('rbac.two_factor.recovery_code_count'); $i++) {
            $codes[] = $this->randomGroup().'-'.$this->randomGroup();
        }

        $user->forceFill(['two_factor_recovery_codes' => array_map(fn (string $code): string => Hash::make(RecoveryCodeFormat::normalise($code)), $codes)])->save();

        return $codes;
    }

    private function randomGroup(): string
    {
        $group = '';
        for ($i = 0; $i < 5; $i++) {
            $group .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $group;
    }
}
