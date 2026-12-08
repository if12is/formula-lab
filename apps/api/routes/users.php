<?php

use App\Http\Controllers\User\UserController;
use Illuminate\Support\Facades\Route;

/* U-01: the owner's account management. Loaded from routes/web.php inside `auth` and `area:users` (owner only). */
Route::prefix('users')->name('users.')->group(function (): void {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::post('/', [UserController::class, 'store'])->name('store');
    Route::put('{user}/role', [UserController::class, 'updateRole'])->whereNumber('user')->name('role.update');
    Route::post('{user}/disable', [UserController::class, 'disable'])->whereNumber('user')->name('disable');
    Route::post('{user}/enable', [UserController::class, 'enable'])->whereNumber('user')->name('enable');
});
