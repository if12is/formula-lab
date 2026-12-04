<?php

namespace App\Support\Clock;

/** The operating system's monotonic clock (PHP's hrtime). */
final class HrtimeMonotonicClock implements MonotonicClock
{
    public function nanoseconds(): int
    {
        return hrtime(true);
    }
}
