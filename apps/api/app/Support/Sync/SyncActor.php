<?php

namespace App\Support\Sync;

/** Who a sync request comes from: the tenant of the verified licence and the device that sent it. No person (U-01, users and roles, is an owner blocker). */
final readonly class SyncActor
{
    public function __construct(public string $tenantId, public string $deviceId) {}
}
