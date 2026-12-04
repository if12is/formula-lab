<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\SystemHealthService;
use App\Services\Monitoring\UptimeSelfCheckService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** V-04: the probes (no session, no login at the edge) and the operator screen. */
class HealthController extends Controller
{
    public function __construct(private SystemHealthService $health, private UptimeSelfCheckService $selfCheck) {}

    /** Liveness: the process answers. Touches nothing, so a slow database never gets the container restarted. */
    public function live(): JsonResponse
    {
        return response()->json(['status' => 'ok'])->header('Cache-Control', 'no-store');
    }

    /** Readiness: 200 while every critical check passes, 503 otherwise. Statuses only, no detail text. */
    public function ready(): JsonResponse
    {
        $report = $this->health->report();

        return response()->json($report->toPublicArray(), $report->ready ? 200 : 503)->header('Cache-Control', 'no-store');
    }

    public function show(): InertiaResponse
    {
        return Inertia::render('System/Health', [
            'report' => $this->health->report()->toArray(),
            'lastSelfCheck' => $this->selfCheck->last(),
            'criticalKeys' => (array) config('monitoring.health.critical'),
            'selfCheckEveryMinutes' => (int) config('monitoring.self_check.every_minutes'),
            'urls' => ['live' => route('health.live', [], false), 'ready' => route('health.ready', [], false), 'refresh' => route('system.health', [], false)],
        ]);
    }
}
