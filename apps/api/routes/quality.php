<?php

use App\Http\Controllers\Quality\DataQualityController;
use App\Http\Controllers\Quality\MeasurementController;
use Illuminate\Support\Facades\Route;

/*
| Quality of the data and measurements of the platform (phases X and W): how trustworthy the values real calculations used are (X-01),
| and what the optimizer, the batches and the batch calculation actually did (W-03). Loaded from routes/web.php, so it shares the web middleware group.
*/

Route::get('data-quality', [DataQualityController::class, 'index'])->name('data-quality.index');
Route::post('data-quality/snapshot', [DataQualityController::class, 'snapshot'])->name('data-quality.snapshot');
Route::prefix('measurements')->name('measurements.')->group(function (): void {
    Route::get('/', [MeasurementController::class, 'index'])->name('index');
    Route::get('optimizer', [MeasurementController::class, 'optimizer'])->name('optimizer');
    Route::get('batches', [MeasurementController::class, 'batches'])->name('batches');
    Route::get('timing', [MeasurementController::class, 'timing'])->name('timing');
});
