<?php

namespace App\Http\Controllers\Sync;

use App\Enums\Sync\SyncResolution;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sync\ResolveSyncConflictRequest;
use App\Models\SyncConflict;
use App\Services\Sync\SyncConflictListService;
use App\Services\Sync\SyncConflictResolveService;
use App\Services\Sync\SyncStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** V-07: the screen where the conflicts of the desktop sync are shown side by side and decided by a person (never resolved by the system). */
class SyncConflictController extends Controller
{
    public function __construct(
        private SyncConflictListService $listService,
        private SyncConflictResolveService $resolveService,
        private SyncStatusService $statusService,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Sync/Conflicts', [
            'list' => $this->listService->list($request),
            'status' => $this->statusService->summary(),
            'resolutions' => SyncResolution::options(),
        ]);
    }

    public function resolve(ResolveSyncConflictRequest $request, SyncConflict $conflict): RedirectResponse
    {
        try {
            $this->resolveService->resolve(
                $conflict,
                SyncResolution::from($request->validated('decision')),
                $request->validated('reason'),
                $request->mergeFields(),
                $request->user(),
            );
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', __('sync.resolved'));
    }
}
