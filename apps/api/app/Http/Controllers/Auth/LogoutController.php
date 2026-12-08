<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Users\SignInService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** U-01: sign out. The session is invalidated and its token renewed. */
class LogoutController extends Controller
{
    public function __construct(private SignInService $signIn) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $this->signIn->signOut($request);

        return redirect()->route('login')->with('success', __('access.signed_out'));
    }
}
