<?php

namespace App\Support\UsageRanges;

use App\Enums\UsageRanges\UsageRangeLevel;

/** The statistics of one substance in one product category, percents as exact decimal text. */
final readonly class UsageRangeGroup
{
    public function __construct(
        public UsageRangeLevel $level,
        public string $generalCategory,
        public string $family,
        public string $type,
        public string $substanceKey,
        public ?string $dtxsid,
        public ?string $cas,
        public string $substanceName,
        public int $records,
        public int $documents,
        public int $sources,
        public string $minPercent,
        public string $medianPercent,
        public string $maxPercent,
    ) {}

    /** The identity of the group across imports. */
    public function key(): string
    {
        return implode("\x1f", [$this->level->value, $this->generalCategory, $this->family, $this->type, $this->substanceKey]);
    }

    /** A fingerprint of every stored statistic: equal hashes mean an import changed nothing. */
    public function hash(): string
    {
        return hash('sha256', implode("\x1f", [$this->key(), $this->dtxsid, $this->cas, $this->substanceName, $this->records, $this->documents, $this->sources, $this->minPercent, $this->medianPercent, $this->maxPercent]));
    }
}
