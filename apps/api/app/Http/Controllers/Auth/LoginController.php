<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Domain\AccessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Users\SignInOutcome;
use App\Services\Users\SignInService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** U-01: the sign-in screen and its submit. */
class LoginController extends Controller
{
    public function __construct(private SignInService $signIn) {}

    public function show(): InertiaResponse
    {
        return Inertia::render('Auth/Login', [
            'urls' => ['login' => route('login.attempt', [], false)],
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        try {
            $outcome = $this->signIn->signIn($request, $request->validated('email'), $request->validated('password'), (bool) $request->validated('remember'));
        } catch (AccessException $exception) {
            // The e-mail is sent back so the form keeps it; the password never is. The failure is one message (`credentials`) shown above the form: it never says which of the two was wrong.
            return back()->withInput($request->only('email'))->withErrors(['credentials' => $exception->getMessage()]);
        }

        // An account with the second factor on has passed the password only: the code comes next (U-08).
        if ($outcome === SignInOutcome::TwoFactorRequired) {
            return redirect()->route('two-factor.challenge');
        }

        return redirect()->intended(route('home', [], false));
    }
}
