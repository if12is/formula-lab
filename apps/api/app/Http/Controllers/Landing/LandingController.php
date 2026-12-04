<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Services\Landing\LandingPageService;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** W-05: the public marketing page. Read only; every figure is read from config/plans.php through the service. */
class LandingController extends Controller
{
    public function __construct(private LandingPageService $landingService) {}

    public function show(): InertiaResponse
    {
        return Inertia::render('Landing/Show', $this->landingService->page());
    }
}
