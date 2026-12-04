<?php

use App\Http\Controllers\Shipping\ShippingDocumentController;
use Illuminate\Support\Facades\Route;

/*
| Shipping-document reading (P-12): the list and upload, and the review screen (confirm, edit or reject each row of the draft shipment).
| Loaded from routes/web.php.
*/

Route::prefix('shipping-documents')->name('shipping-documents.')->group(function (): void {
    Route::get('/', [ShippingDocumentController::class, 'index'])->name('index');
    Route::post('/', [ShippingDocumentController::class, 'store'])->middleware('throttle:uploads')->name('store');

    Route::prefix('{extraction}')->whereUuid('extraction')->group(function (): void {
        Route::get('/', [ShippingDocumentController::class, 'show'])->name('show');
        Route::get('file', [ShippingDocumentController::class, 'file'])->name('file');
        Route::post('confirm', [ShippingDocumentController::class, 'confirm'])->name('confirm');
        Route::post('reject', [ShippingDocumentController::class, 'reject'])->name('reject');
    });
});
