<?php

use App\Http\Controllers\Landing\LandingController;
use Illuminate\Support\Facades\Route;

/*
| W-05: the public landing page. It sits in the web group (locale, theme cookie, Inertia) but is open past the terms gate (config terms.open_routes) and
| past the plan gate (config plans.always_open): a visitor who has accepted nothing and holds no license can read it. It is NOT outside the
| edge login in docker/prod/Caddyfile: the same edge rules as every other page apply until the owner exempts /welcome there (HUMAN-TODO W-05).
| Loaded from routes/web.php. `/` stays the dashboard.
*/
Route::get('welcome', [LandingController::class, 'show'])->name('landing.show');
