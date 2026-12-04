<?php

use App\Http\Controllers\ComingSoonController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dev\ListDemoController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('home');

Route::put('/settings/theme', [SettingsController::class, 'theme'])->name('settings.theme');
Route::put('/settings/nav-layout', [SettingsController::class, 'navLayout'])->name('settings.nav-layout');
Route::put('/settings/locale', [SettingsController::class, 'locale'])->name('settings.locale');
Route::put('/settings/display-currency', [SettingsController::class, 'displayCurrency'])->name('settings.display-currency');

require __DIR__.'/formulation.php';
require __DIR__.'/families.php';
require __DIR__.'/starting-points.php';
require __DIR__.'/packaging.php';
require __DIR__.'/costing.php';
require __DIR__.'/landed.php';
require __DIR__.'/lab.php';
require __DIR__.'/production.php';
require __DIR__.'/pricing.php';
require __DIR__.'/ladder.php';
require __DIR__.'/tiers.php';
require __DIR__.'/compliance.php';
require __DIR__.'/eda.php';
require __DIR__.'/calculators.php';
require __DIR__.'/settings.php';
require __DIR__.'/terms.php';
require __DIR__.'/exports.php';
require __DIR__.'/coa.php';
require __DIR__.'/shipping-documents.php';
require __DIR__.'/quality.php';
require __DIR__.'/reference-data.php';
require __DIR__.'/data-qa.php';
require __DIR__.'/sync.php';
require __DIR__.'/system.php';
require __DIR__.'/landing.php';

// Sidebar destinations that are not built yet. A section leaves this list when it gets its own route.
Route::get('/{section}', ComingSoonController::class)
    ->whereIn('section', config('ui.placeholder_sections'))
    ->name('coming-soon');

// Test-only playground for the shared list building blocks (S-02). Never registered in production.
if (app()->environment('local', 'testing')) {
    Route::prefix('__dev/list-demo')->name('dev.list-demo.')->group(function () {
        Route::get('/', [ListDemoController::class, 'index'])->name('index');
        Route::get('/materials', [ListDemoController::class, 'materials'])->name('materials');
        Route::get('/functions', [ListDemoController::class, 'functions'])->name('functions');
    });
}
