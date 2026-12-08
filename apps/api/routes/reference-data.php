<?php

use App\Http\Controllers\ReferenceData\LicenceRegisterExportController;
use App\Http\Controllers\ReferenceData\ObfIngredientOptionsController;
use App\Http\Controllers\ReferenceData\ReferenceDataController;
use App\Http\Controllers\ReferenceData\ReferenceWatchController;
use Illuminate\Support\Facades\Route;

/*
| E-01 / E-07 / E-13: read-only browser of the regulatory reference data the etl:cosing and etl:ifra commands import. The tab is the `view`
| (cosing, ifra, categories), bound to App\Enums\ReferenceData\ReferenceView. Loaded from routes/web.php, so it shares the web middleware group.
*/

Route::prefix('reference-data')->name('reference-data.')->group(function (): void {
    Route::get('/', [ReferenceDataController::class, 'index'])->name('index');
    Route::get('licences/export/{format}', LicenceRegisterExportController::class)->name('licences.export');
    Route::post('watch/{check}/acknowledge', [ReferenceWatchController::class, 'acknowledge'])->whereUuid('check')->name('watch.acknowledge');
    Route::get('obf/ingredients', ObfIngredientOptionsController::class)->name('obf.ingredients');
    Route::get('{view}', [ReferenceDataController::class, 'show'])->name('show');
});
