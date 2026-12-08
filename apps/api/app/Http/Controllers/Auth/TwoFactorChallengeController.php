<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Domain\AccessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Services\Users\TwoFactorChallengeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** U-08: the code step of sign-in, for an account that turned the second factor on. */
class TwoFactorChallengeController extends Controller
{
    public function __construct(private TwoFactorChallengeService $challenge) {}

    public function show(Request $request): InertiaResponse|RedirectResponse
    {
        $user = $this->challenge->pendingUser($request);
        if ($user === null) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactorChallenge', [
            'account' => $user->email,
            'pendingMinutes' => (int) config('rbac.two_factor.pending_minutes'),
            'digits' => (int) config('rbac.two_factor.digits'),
            'urls' => ['verify' => route('two-factor.verify', [], false), 'cancel' => route('two-factor.cancel', [], false)],
        ]);
    }

    public function store(TwoFactorChallengeRequest $request): RedirectResponse
    {
        try {
            $this->challenge->complete($request, $request->validated('code'));
        } catch (AccessException $exception) {
            // An expired step starts over from the password; a wrong code stays on this screen.
            if ($exception->reason === 'two_factor_expired') {
                return redirect()->route('login')->with('error', $exception->getMessage());
            }

            return back()->withErrors(['code' => $exception->getMessage()]);
        }

        return redirect()->intended(route('home', [], false));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->challenge->cancel($request);

        return redirect()->route('login');
    }
}
