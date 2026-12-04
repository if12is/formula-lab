<?php

namespace App\Support\Clock;

use LogicException;

/** A monotonic clock that reads the given values one after another, for tests. */
final class ScriptedMonotonicClock implements MonotonicClock
{
    private int $next = 0;

    /** @param  list<int>  $readings Nanoseconds, in the order they are read. */
    public function __construct(private readonly array $readings) {}

    public function nanoseconds(): int
    {
        if (! array_key_exists($this->next, $this->readings)) {
            throw new LogicException('The scripted monotonic clock has no more readings.');
        }

        return $this->readings[$this->next++];
    }
}
