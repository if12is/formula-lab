<?php

use App\Http\Controllers\System\HealthController;
use Illuminate\Support\Facades\Route;

/*
| V-04: probes for the container healthcheck and an external uptime monitor. Registered from bootstrap/app.php without the web middleware
| group: no session (so no database touch on the liveness path), no cookies, no terms gate. Caddy leaves /health/* outside the edge login.
*/
Route::get('health/live', [HealthController::class, 'live'])->name('health.live');
Route::get('health/ready', [HealthController::class, 'ready'])->name('health.ready');
