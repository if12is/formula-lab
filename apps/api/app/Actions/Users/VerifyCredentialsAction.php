<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Finds the account for an e-mail address and checks the password. Without an account it still runs one hash check, so an unknown address and
 * a wrong password cost the same time (no user enumeration by timing).
 */
final class VerifyCredentialsAction
{
    public function __invoke(string $email, string $password): ?User
    {
        $user = User::query()->where('email', mb_strtolower(trim($email)))->first();

        if ($user === null) {
            Hash::check($password, $this->unusableHash());

            return null;
        }

        return Hash::check($password, (string) $user->getAuthPassword()) ? $user : null;
    }

    /** A valid hash of the configured driver that no password matches. */
    private function unusableHash(): string
    {
        static $hash = [];

        return $hash[config('hashing.driver')] ??= Hash::make(bin2hex(random_bytes(16)));
    }
}
