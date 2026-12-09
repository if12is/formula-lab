<?php

namespace App\Support\DTOs;

/** What the rewrite of stored copies (encrypt or decrypt) scanned and did, summed over the columns it visited. */
final readonly class StoredCopiesReport
{
    /** @param  list<array{column: string, id: string, reason: string}>  $failures */
    public function __construct(
        public bool $dryRun,
        public int $scanned = 0,
        public int $pending = 0,
        public int $rewritten = 0,
        public int $alreadyDone = 0,
        public array $failures = [],
    ) {}

    public function merge(self $other): self
    {
        return new self($this->dryRun, $this->scanned + $other->scanned, $this->pending + $other->pending, $this->rewritten + $other->rewritten, $this->alreadyDone + $other->alreadyDone, [...$this->failures, ...$other->failures]);
    }

    public function succeeded(): bool
    {
        return $this->failures === [];
    }
}
