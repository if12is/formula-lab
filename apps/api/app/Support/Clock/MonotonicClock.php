<?php

namespace App\Support\Clock;

/**
 * The one source of elapsed time for measurements (W-03). It only goes forward and has no calendar: two readings subtracted give how long
 * something took, whatever the wall clock did meanwhile. Injected, so a test binds a scripted one and the engine never reads a clock.
 */
interface MonotonicClock
{
    /** A reading in nanoseconds from an arbitrary start. */
    public function nanoseconds(): int;
}
