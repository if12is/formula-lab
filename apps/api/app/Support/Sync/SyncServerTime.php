<?php

namespace App\Support\Sync;

use App\Support\Clock\Clock;

/**
 * The one place the sync responses get their `server_time` (UTC, `Y-m-dTH:i:sZ`): the Laravel Clock, never the engine. A desktop that
 * synced over https uses it as a trusted time to clear a clock set-back (U-09), so it must come from the same Clock the licence is judged by.
 */
final class SyncServerTime
{
    public function __construct(private readonly Clock $clock) {}

    public function now(): string
    {
        return $this->clock->now()->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
