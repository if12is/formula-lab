<?php

namespace App\Support\UsageRanges;

/** One reported amount of one substance in one product, in weight-fraction units (see FractionScale): the lowest and highest the product states, and its single figure (null when it states only a range: the engine uses the mid-point). */
final readonly class CpdatRecord
{
    public function __construct(
        public string $substanceKey,
        public ?string $dtxsid,
        public ?string $cas,
        public string $substanceName,
        public string $generalCategory,
        public string $family,
        public string $type,
        public string $documentId,
        public string $dataSource,
        public int $low,
        public int $high,
        public ?int $central,
    ) {}
}
