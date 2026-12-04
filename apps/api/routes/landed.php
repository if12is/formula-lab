<?php

use App\Http\Controllers\Landed\LandedIntakeController;
use App\Http\Controllers\Landed\ShipmentChargeController;
use App\Http\Controllers\Landed\ShipmentController;
use App\Http\Controllers\Landed\ShipmentLineController;
use Illuminate\Support\Facades\Route;

/*
| The landed-cost overlay (G-07, G-08): Formula Lab's own record of a shipment of materials (header, lines, charges) and the engine's
| delivered unit cost of each material. Loaded from routes/web.php, so it shares the web middleware group.
*/

Route::prefix('shipments')->name('shipments.')->group(function (): void {
    Route::get('/', [ShipmentController::class, 'index'])->name('index');
    Route::post('/', [ShipmentController::class, 'store'])->name('store');
    // S-11: the landed cost and the certificates of analysis of the Sanad purchases at intake (the purchase itself stays in Sanad).
    Route::get('intake', [LandedIntakeController::class, 'index'])->name('intake.index');
    Route::get('intake/{purchase}', [LandedIntakeController::class, 'show'])->whereUuid('purchase')->name('intake.show');
    Route::post('intake/{purchase}/draft-shipment', [LandedIntakeController::class, 'draftShipment'])->whereUuid('purchase')->name('intake.draft-shipment');
    Route::get('intake/lines/{line}/coa-options', [LandedIntakeController::class, 'coaOptions'])->whereUuid('line')->name('intake.coa-options');
    Route::post('intake/lines/{line}/coa-link', [LandedIntakeController::class, 'linkCoa'])->whereUuid('line')->name('intake.coa-link');
    Route::get('material/{material}', [ShipmentController::class, 'forMaterial'])->whereUuid('material')->name('material');
    Route::prefix('{shipment}')->whereUuid('shipment')->group(function (): void {
        Route::get('/', [ShipmentController::class, 'show'])->name('show');
        Route::put('/', [ShipmentController::class, 'update'])->name('update');
        Route::delete('/', [ShipmentController::class, 'destroy'])->name('destroy');
        Route::get('cost', [ShipmentController::class, 'cost'])->name('cost');
        Route::post('lines', [ShipmentLineController::class, 'store'])->name('lines.store');
        Route::put('lines/{line}', [ShipmentLineController::class, 'update'])->whereUuid('line')->scopeBindings()->name('lines.update');
        Route::delete('lines/{line}', [ShipmentLineController::class, 'destroy'])->whereUuid('line')->scopeBindings()->name('lines.destroy');
        Route::post('charges', [ShipmentChargeController::class, 'store'])->name('charges.store');
        Route::put('charges/{charge}', [ShipmentChargeController::class, 'update'])->whereUuid('charge')->scopeBindings()->name('charges.update');
        Route::delete('charges/{charge}', [ShipmentChargeController::class, 'destroy'])->whereUuid('charge')->scopeBindings()->name('charges.destroy');
    });
});
