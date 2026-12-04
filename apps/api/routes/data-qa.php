<?php

use App\Http\Controllers\DataQa\DataQaController;
use Illuminate\Support\Facades\Route;

/*
| The data cleaning assistant (P-06): the findings of the engine's checks over stored material data, a scan, and accept or reject of each finding.
| Loaded from routes/web.php.
*/

Route::prefix('data-qa')->name('data-qa.')->group(function (): void {
    Route::get('/', [DataQaController::class, 'index'])->name('index');
    Route::post('scan', [DataQaController::class, 'scan'])->name('scan');

    Route::prefix('{finding}')->whereUuid('finding')->group(function (): void {
        Route::post('accept', [DataQaController::class, 'accept'])->name('accept');
        Route::post('reject', [DataQaController::class, 'reject'])->name('reject');
    });
});
