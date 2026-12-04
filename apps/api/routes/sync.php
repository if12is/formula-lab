<?php

use App\Http\Controllers\Sync\SyncConflictController;
use Illuminate\Support\Facades\Route;

/* V-07: the conflicts of the desktop sync, decided side by side. Loaded from routes/web.php. */
Route::prefix('sync')->name('sync.')->group(function (): void {
    Route::get('conflicts', [SyncConflictController::class, 'index'])->name('conflicts.index');
    Route::post('conflicts/{conflict}/resolve', [SyncConflictController::class, 'resolve'])->whereNumber('conflict')->name('conflicts.resolve');
});
