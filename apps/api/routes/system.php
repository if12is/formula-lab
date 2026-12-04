<?php

use App\Http\Controllers\System\HealthController;
use Illuminate\Support\Facades\Route;

/* V-04: the operator screen of the system. Loaded from routes/web.php. */
Route::get('system/health', [HealthController::class, 'show'])->name('system.health');
