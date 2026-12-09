<?php

use App\Enums\Sanad\SanadAbility;
use App\Http\Controllers\Api\Assistant\AssistantConsentController;
use App\Http\Controllers\Api\Assistant\AssistantController;
use App\Http\Controllers\Api\Sanad\ChangesController;
use App\Http\Controllers\Api\Sanad\OutboxController;
use App\Http\Controllers\Api\Sync\SyncPullController;
use App\Http\Controllers\Api\Sync\SyncPushController;
use Illuminate\Support\Facades\Route;

// Sanad-initiated link (contract sections 2 and 3). The `api` prefix comes from bootstrap/app.php.
Route::prefix('sanad/v1')->name('sanad.')->middleware('throttle:sanad')->group(function () {
    Route::post('changes', ChangesController::class)
        ->middleware(['sanad.device:'.SanadAbility::ChangesWrite->value, 'idempotent'])
        ->name('changes');

    Route::get('outbox', [OutboxController::class, 'index'])
        ->middleware('sanad.device:'.SanadAbility::OutboxRead->value)
        ->name('outbox.index');

    Route::post('outbox/ack', [OutboxController::class, 'ack'])
        ->middleware(['sanad.device:'.SanadAbility::OutboxAck->value, 'idempotent'])
        ->name('outbox.ack');
});

// The Claude Haiku formulation assistant (phase P). Behind sign-in (U-01): the question, its usage record and the consent carry the user and the tenant; the
// roles that may use it are the `assistant` area (config/rbac.php). The model key stays on the server. The rate limit is per user.
// It lives in the browser session (cookie + CSRF) because the privacy consent (P-10) belongs to the session, and it is a 404 while config assistant.enabled is off.
Route::prefix('assistant')->name('assistant.')->middleware(['assistant.enabled', 'assistant.session', 'auth', 'active', 'area:assistant', 'throttle:assistant'])->group(function () {
    Route::post('ask', [AssistantController::class, 'ask'])->name('ask');
    Route::get('consent', [AssistantConsentController::class, 'show'])->name('consent.show');
    Route::post('consent', [AssistantConsentController::class, 'grant'])->name('consent.grant');
    Route::delete('consent', [AssistantConsentController::class, 'revoke'])->name('consent.revoke');
});

// The desktop sync (V-07, plan/02-specs/desktop-offline.md): signed-licence authenticated (U-09), no session, no CSRF.
Route::prefix('sync')->name('api.sync.')->middleware(['throttle:sync', 'sync.licence'])->group(function () {
    Route::post('push', SyncPushController::class)->name('push');
    Route::get('pull', SyncPullController::class)->name('pull');
});
