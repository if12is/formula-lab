<?php

namespace App\Support\UsageRanges;

/** What the reader did with every row of the file: read, in the product scope, used, and why each of the others was left out. */
final class CpdatReadCounts
{
    public int $read = 0;

    public int $inScope = 0;

    public int $used = 0;

    /** @var array<string, int> */
    public array $excluded = [];

    public function exclude(string $reason): void
    {
        $this->excluded[$reason] = ($this->excluded[$reason] ?? 0) + 1;
    }
}
