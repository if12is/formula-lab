<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\Domain\AccessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ConfirmTwoFactorRequest;
use App\Http\Requests\Account\DisableTwoFactorRequest;
use App\Http\Requests\Account\RegenerateRecoveryCodesRequest;
use App\Services\Account\SessionManagementService;
use App\Services\Account\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * U-08: the signed-in person's own security screen: the optional second factor (set up, recovery codes, turn off) and their browser sessions.
 * Every action is about the account that is signed in; there is no id in any URL but a session's own.
 */
class SecurityController extends Controller
{
    /** Where the recovery codes wait for the one request that shows them. */
    private const FLASH_RECOVERY_CODES = 'recovery_codes';

    public function __construct(private TwoFactorService $twoFactor, private SessionManagementService $sessions) {}

    public function show(Request $request): InertiaResponse
    {
        $user = $request->user();

        return Inertia::render('Account/Security', [
            'twoFactor' => [
                'enabled' => $user->hasTwoFactorEnabled(),
                'pending' => $this->twoFactor->pendingSetup($user),
                'confirmedAt' => $user->getAttribute('two_factor_confirmed_at')?->toIso8601String(),
                'recoveryRemaining' => $this->twoFactor->remainingRecoveryCodes($user),
                'digits' => (int) config('rbac.two_factor.digits'),
            ],
            // Shown once, in the response to the request that made them; a reload does not show them again.
            'recoveryCodes' => $request->session()->get(self::FLASH_RECOVERY_CODES),
            'sessions' => $this->sessions->list($user, $request->session()->getId()),
            'urls' => [
                'begin' => route('account.two-factor.begin', [], false),
                'cancelSetup' => route('account.two-factor.cancel-setup', [], false),
                'confirm' => route('account.two-factor.confirm', [], false),
                'disable' => route('account.two-factor.disable', [], false),
                'recoveryCodes' => route('account.two-factor.recovery-codes', [], false),
                'revokeOthers' => route('account.sessions.revoke-others', [], false),
            ],
        ]);
    }

    public function begin(Request $request): RedirectResponse
    {
        try {
            $this->twoFactor->begin($request->user());
        } catch (AccessException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back();
    }

    public function cancelSetup(Request $request): RedirectResponse
    {
        $this->twoFactor->cancelSetup($request->user());

        return back();
    }

    public function confirm(ConfirmTwoFactorRequest $request): RedirectResponse
    {
        try {
            $codes = $this->twoFactor->confirm($request->user(), $request->validated('code'), $request->ip());
        } catch (AccessException $exception) {
            return back()->withErrors(['code' => $exception->getMessage()]);
        }

        return back()->with(self::FLASH_RECOVERY_CODES, $codes)->with('success', __('account.two_factor.enabled'));
    }

    public function disable(DisableTwoFactorRequest $request): RedirectResponse
    {
        try {
            $this->twoFactor->disable($request->user(), $request->validated('password'), $request->validated('code'), $request->ip());
        } catch (AccessException $exception) {
            return back()->withErrors(['disable' => $exception->getMessage()]);
        }

        return back()->with('success', __('account.two_factor.disabled'));
    }

    public function regenerateRecoveryCodes(RegenerateRecoveryCodesRequest $request): RedirectResponse
    {
        try {
            $codes = $this->twoFactor->regenerateRecoveryCodes($request->user(), $request->validated('password'), $request->ip());
        } catch (AccessException $exception) {
            return back()->withErrors(['recovery' => $exception->getMessage()]);
        }

        return back()->with(self::FLASH_RECOVERY_CODES, $codes)->with('success', __('account.two_factor.recovery_regenerated'));
    }

    public function revokeSession(Request $request, string $session): RedirectResponse
    {
        try {
            $this->sessions->revoke($request->user(), $session, $request->session()->getId(), $request->ip());
        } catch (AccessException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', __('account.sessions.revoked'));
    }

    public function revokeOtherSessions(Request $request): RedirectResponse
    {
        $count = $this->sessions->revokeOthers($request->user(), $request->session()->getId(), $request->ip());

        return back()->with('success', trans_choice('account.sessions.others_revoked', $count, ['count' => $count]));
    }
}
