<?php

use App\Http\Controllers\Account\SecurityController;
use Illuminate\Support\Facades\Route;

/*
| U-08: the signed-in person's own security screen. Open to every role (no `area:`): it only ever touches the account that is signed in.
| Loaded from routes/web.php inside the `auth` group. The route names stay in config plans.always_open (`account.*`): securing your own account is not a plan feature.
*/
Route::prefix('account/security')->name('account.')->group(function (): void {
    Route::get('/', [SecurityController::class, 'show'])->name('security');
    Route::post('two-factor', [SecurityController::class, 'begin'])->name('two-factor.begin');
    Route::post('two-factor/confirm', [SecurityController::class, 'confirm'])->name('two-factor.confirm');
    Route::delete('two-factor/setup', [SecurityController::class, 'cancelSetup'])->name('two-factor.cancel-setup');
    Route::delete('two-factor', [SecurityController::class, 'disable'])->name('two-factor.disable');
    Route::post('two-factor/recovery-codes', [SecurityController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
    Route::delete('sessions', [SecurityController::class, 'revokeOtherSessions'])->name('sessions.revoke-others');
    Route::delete('sessions/{session}', [SecurityController::class, 'revokeSession'])->where('session', '[A-Za-z0-9]{20,64}')->name('sessions.revoke');
});
