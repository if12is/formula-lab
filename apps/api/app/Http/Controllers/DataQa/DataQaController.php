<?php

namespace App\Http\Controllers\DataQa;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\DataQa\DecideDataQaFindingRequest;
use App\Models\DataQaFinding;
use App\Services\DataQa\DataQaDecisionService;
use App\Services\DataQa\DataQaListService;
use App\Services\DataQa\DataQaScanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** P-06: the review screen of the data cleaning assistant: findings of the engine's checks, and a person's accept or reject of each. */
class DataQaController extends Controller
{
    public function __construct(
        private DataQaListService $listService,
        private DataQaScanService $scanService,
        private DataQaDecisionService $decisionService,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('DataQa/Index', [
            'list' => $this->listService->list($request, route('materials.search', [], false)),
            'urls' => ['scan' => route('data-qa.scan', [], false)],
            'slipCheckActive' => config('data_qa.unit_slip_tolerance_pct') !== null,
        ]);
    }

    public function scan(): RedirectResponse
    {
        try {
            $result = $this->scanService->scan();
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $flash = collect([__('data_qa.scanned', ['detected' => $result['detected'], 'new' => $result['new'], 'resolved' => $result['resolved']])]);
        if ($result['skipped'] !== []) {
            $flash->push(__('data_qa.slip_skipped'));
        }

        return back()->with('success', $flash->implode(' '));
    }

    public function accept(DecideDataQaFindingRequest $request, DataQaFinding $finding): RedirectResponse
    {
        try {
            $this->decisionService->accept($finding, $request->validated('reason'), $request->user()?->getKey());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', __('data_qa.accepted'));
    }

    public function reject(DecideDataQaFindingRequest $request, DataQaFinding $finding): RedirectResponse
    {
        try {
            $this->decisionService->reject($finding, $request->validated('reason'), $request->user()?->getKey());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', __('data_qa.rejected'));
    }
}
