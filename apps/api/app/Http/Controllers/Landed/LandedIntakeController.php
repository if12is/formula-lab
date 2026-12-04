<?php

namespace App\Http\Controllers\Landed;

use App\Http\Controllers\Controller;
use App\Services\Landed\IntakeDetailService;
use App\Services\Landed\IntakeListService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** S-11: the Sanad purchases at intake with their landed cost and the certificates of analysis of their lots. Read-only: purchases live in Sanad. */
class LandedIntakeController extends Controller
{
    public function __construct(
        private IntakeListService $listService,
        private IntakeDetailService $detailService,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Landed/Intake/Index', ['list' => $this->listService->list($request)]);
    }

    public function show(string $purchase): InertiaResponse
    {
        return Inertia::render('Landed/Intake/Show', $this->detailService->page($purchase) ?? abort(404));
    }
}
