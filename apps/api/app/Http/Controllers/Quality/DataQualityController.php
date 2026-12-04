<?php

namespace App\Http\Controllers\Quality;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quality\TakeDataQualitySnapshotRequest;
use App\Services\Quality\DataQualityPageService;
use App\Services\Quality\DataQualitySnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** X-01: the share of each confidence level among the values real calculations used, per product family, with the values behind it. */
class DataQualityController extends Controller
{
    public function __construct(
        private DataQualityPageService $page,
        private DataQualitySnapshotService $snapshots,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Quality/DataQuality', $this->page->page($request, $request->user()));
    }

    public function snapshot(TakeDataQualitySnapshotRequest $request): RedirectResponse
    {
        try {
            $this->snapshots->take($request->user());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('data-quality.index')->with('success', __('data_quality.snapshot_taken'));
    }
}
