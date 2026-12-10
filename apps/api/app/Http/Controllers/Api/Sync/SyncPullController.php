<?php

namespace App\Http\Controllers\Api\Sync;

use App\Exceptions\Domain\SyncException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sync\PullSyncChangesRequest;
use App\Services\Sync\SyncPullService;
use App\Support\Sync\SyncServerTime;
use Illuminate\Http\JsonResponse;

/** `GET /api/sync/pull?since=`: what changed after a change sequence, for the tenant of the licence. */
class SyncPullController extends Controller
{
    public function __construct(private SyncPullService $pull, private SyncServerTime $serverTime) {}

    public function __invoke(PullSyncChangesRequest $request): JsonResponse
    {
        try {
            return response()->json([...$this->pull->pull($request->actor(), (int) $request->validated('since')), 'server_time' => $this->serverTime->now()]);
        } catch (SyncException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status);
        }
    }
}
