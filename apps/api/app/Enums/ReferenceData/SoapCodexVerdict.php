<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/**
 * How a soapformulator.com value stands against the Codex range read from the standard (E-08). A prompt to review, never a decision on which side is right.
 * Ordered by severity: conflict (the two ranges share no value), partial (they overlap but the soapformulator range reaches outside Codex's), consistent
 * (it lies inside Codex's range), no_codex (no Codex range of that oil and property is stored, so nothing can be compared).
 */
enum SoapCodexVerdict: string
{
    use HasOptions;

    case Conflict = 'conflict';
    case Partial = 'partial';
    case Consistent = 'consistent';
    case NoCodex = 'no_codex';

    /** Higher is worse; the verdict of a record is its worst property's. */
    public function severity(): int
    {
        return match ($this) {
            self::Conflict => 3,
            self::Partial => 2,
            self::Consistent => 1,
            self::NoCodex => 0,
        };
    }
}
