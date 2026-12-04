<?php

use App\Http\Controllers\StartingPoints\StartingPointController;
use App\Http\Controllers\UsageRanges\UsageRangeController;
use Illuminate\Support\Facades\Route;

/*
| SP-1: sourced starting points (ranges per role and suggested formulas, each with its source and confidence).
| Loaded from routes/web.php, so it shares the web middleware group. A starting formula is addressed by its code.
*/

Route::prefix('starting-points')->name('starting-points.')->group(function (): void {
    Route::get('/', [StartingPointController::class, 'index'])->name('index');
    // E-06: reported usage ranges read from EPA CPDat (read-only; the import runs from the command line).
    Route::get('usage-ranges', [UsageRangeController::class, 'index'])->name('usage-ranges');
    Route::post('formulas/{startingFormula:code}/use', [StartingPointController::class, 'use'])->name('use');
});
