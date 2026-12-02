<?php

namespace App\Http\Controllers\Production;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\RecordBatchActualCostRequest;
use App\Models\ProductionBatch;
use App\Services\Production\BatchActualCostService;
use App\Services\Production\BatchCostListService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** Q-06: the actual cost of closed batches against the calculated cost. */
class ProductionBatchCostController extends Controller
{
    public function __construct(
        private BatchActualCostService $actualCost,
        private BatchCostListService $listService,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Production/BatchCosts/Index', [
            'list' => $this->listService->list($request, route('production.formulas.options', [], false)),
            'settings' => ['threshold_pct' => config('production.cost_variance_threshold_pct')],
        ]);
    }

    public function store(RecordBatchActualCostRequest $request, ProductionBatch $batch): RedirectResponse
    {
        try {
            $this->actualCost->record($batch, $request->user());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', __('production.actual_cost.recorded'));
    }
}
