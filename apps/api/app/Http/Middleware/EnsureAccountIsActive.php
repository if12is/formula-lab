<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * U-01: an account the owner disabled, or one that holds no role, is signed out on its next request (a disabled account cannot sign in either).
 * Runs behind `auth`, so the session of a disabled account does not outlive the owner's decision.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ($user->isDisabled() || $user->roleEnum() === null)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => __('exceptions.access_disabled')], 401);
            }

            return redirect()->route('login')->with('error', __('exceptions.access_disabled'));
        }

        return $next($request);
    }
}
