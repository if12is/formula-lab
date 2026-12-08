<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use Illuminate\Support\Facades\Route;

/*
| U-01: sign in and out of the browser session (e-mail + password). Loaded from routes/web.php, outside the `auth` group: these are the doors.
| Both are open past the terms gate and the plan gate (config terms.open_routes, plans.always_open). Password reset by e-mail is not built until a
| real mail transport exists (HUMAN-TODO U-01); `php artisan user:set-password` is the server-side recovery.
*/
Route::middleware('guest')->group(function (): void {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.attempt');
});

Route::post('logout', LogoutController::class)->middleware(['auth', 'active'])->name('logout');
