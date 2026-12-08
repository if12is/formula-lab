<?php

use App\Http\Controllers\ComingSoonController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dev\ListDemoController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

/*
| U-01: everything is behind sign-in (`auth`), except the doors (routes/auth.php), the public landing page, the preference cookies the sign-in screen itself
| uses (theme, language: no data) and the machine endpoints, which authenticate by their own means (Sanad device tokens, the signed licence, health probes).
| Inside, each route file is a group opened to the roles config/rbac.php lists for its area (`area:<name>`). Field visibility (config/field_visibility.php)
| then strips what a role that may open a screen may not receive.
*/
Route::put('/settings/theme', [SettingsController::class, 'theme'])->name('settings.theme');
Route::put('/settings/nav-layout', [SettingsController::class, 'navLayout'])->name('settings.nav-layout');
Route::put('/settings/locale', [SettingsController::class, 'locale'])->name('settings.locale');
Route::put('/settings/display-currency', [SettingsController::class, 'displayCurrency'])->name('settings.display-currency');

require __DIR__.'/auth.php';
require __DIR__.'/landing.php';

Route::middleware(['auth', 'auth.session', 'active'])->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('home');

    Route::group([], base_path('routes/terms.php'));
    Route::group([], base_path('routes/account.php'));

    Route::middleware('area:formulas')->group(function (): void {
        foreach (['formulation', 'families', 'starting-points', 'packaging', 'calculators', 'reference-data'] as $file) {
            Route::group([], base_path("routes/{$file}.php"));
        }
    });
    Route::middleware('area:lab')->group(function (): void {
        foreach (['lab', 'compliance', 'eda', 'coa', 'tiers', 'data-qa'] as $file) {
            Route::group([], base_path("routes/{$file}.php"));
        }
    });
    Route::middleware('area:costs')->group(function (): void {
        foreach (['costing', 'landed', 'pricing', 'ladder', 'shipping-documents'] as $file) {
            Route::group([], base_path("routes/{$file}.php"));
        }
    });
    Route::middleware('area:production')->group(base_path('routes/production.php'));
    Route::middleware('area:quality')->group(base_path('routes/quality.php'));
    Route::middleware('area:exports')->group(base_path('routes/exports.php'));
    Route::middleware('area:system')->group(function (): void {
        foreach (['system', 'sync'] as $file) {
            Route::group([], base_path("routes/{$file}.php"));
        }
    });
    Route::middleware('area:users')->group(base_path('routes/users.php'));
    // Settings: the exchange rates are costs, the licence is the operator's (the groups are inside the file).
    Route::group([], base_path('routes/settings.php'));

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
});
