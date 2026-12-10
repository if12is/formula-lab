<?php

namespace App\Http\Controllers\Api\Sync;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sync\PushSyncBatchRequest;
use App\Services\Sync\SyncPushService;
use App\Support\DTOs\SyncEntryResult;
use App\Support\Sync\SyncServerTime;
use Illuminate\Http\JsonResponse;

/** `POST /api/sync/push`: a batch of outbox entries from a desktop; one result per entry (applied, duplicate, conflict or rejected). */
class SyncPushController extends Controller
{
    public function __construct(private SyncPushService $push, private SyncServerTime $serverTime) {}

    public function __invoke(PushSyncBatchRequest $request): JsonResponse
    {
        $results = $this->push->push($request->actor(), array_values($request->validated('items')), $request->validated('batch_key'));

        return response()->json([
            'results' => array_map(fn (SyncEntryResult $result): array => $result->toArray(), $results),
            'server_time' => $this->serverTime->now(),
        ]);
    }
}
