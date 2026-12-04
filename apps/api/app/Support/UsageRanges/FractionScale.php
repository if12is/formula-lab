<?php

namespace App\Support\UsageRanges;

use App\Support\ReferenceData\DecimalText;

/**
 * Exact arithmetic for weight fractions without floats or bcmath: a fraction (0 to 1) is held as a whole number of 1e-17 units. A source writes at
 * most 15 decimals, so the half-way point of two values (16 decimals) and the median of two such points (17 decimals) are still whole numbers of
 * units: nothing is ever rounded. A percent is the fraction times 100, i.e. the same whole number read as 1e-15 units.
 */
final class FractionScale
{
    private const DECIMALS = 17;

    private const PERCENT_DECIMALS = 15;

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

        return $units > 10 ** self::DECIMALS ? null : $units;
    }

    /** The percent of a number of units as the shortest exact decimal text ("0.05" fraction units to "5"). */
    public static function toPercent(int $units): string
    {
        $text = str_pad((string) $units, self::PERCENT_DECIMALS + 1, '0', STR_PAD_LEFT);
        $whole = substr($text, 0, -self::PERCENT_DECIMALS);
        $fraction = rtrim(substr($text, -self::PERCENT_DECIMALS), '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    /** @param  list<int>  $sortedUnits  Ascending, not empty. */
    public static function median(array $sortedUnits): int
    {
        $count = count($sortedUnits);
        $middle = intdiv($count, 2);

        return $count % 2 === 1 ? $sortedUnits[$middle] : intdiv($sortedUnits[$middle - 1] + $sortedUnits[$middle], 2);
    }
}
