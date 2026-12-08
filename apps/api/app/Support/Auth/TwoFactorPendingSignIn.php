<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * U-08: who passed the password step and still owes the code. Held in the (server side) session with an expiry, never in a cookie the browser could edit.
 * It is not a login: nothing is signed in until the code is right.
 */
final class TwoFactorPendingSignIn
{
    private const KEY = 'two_factor_pending';

    public function begin(Request $request, User $user, bool $remember): void
    {
        $request->session()->put(self::KEY, [
            'user_id' => $user->getKey(),
            'remember' => $remember,
            'expires_at' => now()->addMinutes((int) config('rbac.two_factor.pending_minutes'))->getTimestamp(),
        ]);
    }

    /** @return array{user: User, remember: bool}|null The account still owing its code, or null when there is none, it expired, or the account no longer needs one. */
    public function current(Request $request): ?array
    {
        $pending = $request->session()->get(self::KEY);
        if (! is_array($pending) || (int) ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            $this->forget($request);

            return null;
        }

        $user = User::query()->find($pending['user_id'] ?? null);
        if ($user === null || $user->isDisabled() || ! $user->hasTwoFactorEnabled()) {
            $this->forget($request);

            return null;
        }

        return ['user' => $user, 'remember' => (bool) ($pending['remember'] ?? false)];
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
