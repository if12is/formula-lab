<?php

namespace App\Http\Controllers\Quality;

use App\Enums\FieldGroup;
use App\Http\Controllers\Controller;
use App\Services\Quality\BatchOutcomeListService;
use App\Services\Quality\BatchTimingListService;
use App\Services\Quality\OptimizerMeasurementListService;
use App\Services\Security\FieldVisibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** W-03: what the optimizer, the batches and the batch calculation actually did, as measured and recorded. */
class MeasurementController extends Controller
{
    public function __construct(
        private OptimizerMeasurementListService $optimizer,
        private BatchOutcomeListService $batches,
        private BatchTimingListService $timing,
        private FieldVisibilityService $visibility,
    ) {}

    /** The first tab the role may see: the optimizer's cost comparison is cost data (U-07). */
    public function index(Request $request): RedirectResponse
    {
        return redirect()->route($this->visibility->allows($request->user(), FieldGroup::Cost) ? 'measurements.optimizer' : 'measurements.batches');
    }

    public function optimizer(Request $request): InertiaResponse
    {
        return Inertia::render('Measurements/Optimizer', $this->optimizer->page($request));
    }

    public function batches(Request $request): InertiaResponse
    {
        return Inertia::render('Measurements/Batches', $this->batches->page($request));
    }

    public function timing(Request $request): InertiaResponse
    {
        return Inertia::render('Measurements/Timing', $this->timing->page($request));
    }
}
