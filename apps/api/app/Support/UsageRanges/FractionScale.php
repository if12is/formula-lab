<?php

namespace App\Support\UsageRanges;

use App\Support\ReferenceData\DecimalText;

/**
 * Reads a weight fraction (0 to 1) from the source text as a whole number of 1e-17 units, without floats or bcmath. A source writes at most 15
 * decimals, so every figure is exact. This is parsing only: the statistics (minimum, median, maximum, mid-points) are the engine's
 * (packages/engine scripts/usage-stats.ts); the whole numbers go to it as strings.
 */
final class FractionScale
{
    /** How many decimals of the fraction one unit stands for (the engine script is told the same number). */
    public const DECIMALS = 17;

    /** A whole fraction (1.0) in units. */
    public const WHOLE = 10 ** self::DECIMALS;

    /** The fraction text ("0.050000000000000", "0E-15", "1") as units, or null when it is not a number from 0 to 1. */
    public static function parse(string $text): ?int
    {
        $plain = DecimalText::normalise($text);

        if ($plain === null) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $plain, 2), 2, '');

        if ($whole !== '0' && $whole !== '1') {
            return null;
        }

        if ($whole === '1' && trim($fraction, '0') !== '') {
            return null;
        }

        $units = (int) ($whole.str_pad($fraction, self::DECIMALS, '0'));

        return $units > self::WHOLE ? null : $units;
    }
}
