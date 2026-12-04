<?php

namespace App\Support\ReferenceData;

/**
 * Exact decimal text from what a source file wrote, without floats. A spreadsheet stores a number as a binary double
 * ("2.2000000000000002" for 2.2); a number is only ever shown to 15 significant digits, so that is what is read back.
 */
final class DecimalText
{
    private const SIGNIFICANT_DIGITS = 15;

    /**
     * A plain non-negative decimal ("0.4", "0,10", "1.6000000000000001E-4") as canonical text ("0.4", "0.1", "0.00016"), or null for
     * anything else (text, a qualifier, a negative number).
     */
    public static function normalise(string $raw): ?string
    {
        $text = trim(str_replace(',', '.', $raw));

        if (preg_match('/^(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/', $text, $match) !== 1) {
            return null;
        }

        $digits = $match[1].($match[2] ?? '');
        $pointAt = strlen($match[1]) + (int) ($match[3] ?? 0);

        $stripped = ltrim($digits, '0');
        $pointAt -= strlen($digits) - strlen($stripped);
        $digits = $stripped;

        if ($digits === '') {
            return '0';
        }

        if (strlen($digits) > self::SIGNIFICANT_DIGITS) {
            $roundUp = $digits[self::SIGNIFICANT_DIGITS] >= '5';
            $digits = substr($digits, 0, self::SIGNIFICANT_DIGITS);

            if ($roundUp) {
                [$digits, $carried] = self::increment($digits);
                $pointAt += $carried ? 1 : 0;
            }
        }

        $digits = rtrim($digits, '0');

        if ($digits === '') {
            return '0';
        }

        if ($pointAt <= 0) {
            return '0.'.str_repeat('0', -$pointAt).$digits;
        }

        if ($pointAt >= strlen($digits)) {
            return $digits.str_repeat('0', $pointAt - strlen($digits));
        }

        return substr($digits, 0, $pointAt).'.'.substr($digits, $pointAt);
    }

    /**
     * @return array{0: string, 1: bool} The digits plus one, and whether a new leading digit appeared.
     */
    private static function increment(string $digits): array
    {
        $characters = str_split($digits);

        for ($index = count($characters) - 1; $index >= 0; $index--) {
            if ($characters[$index] === '9') {
                $characters[$index] = '0';

                continue;
            }

            $characters[$index] = (string) ((int) $characters[$index] + 1);

            return [implode('', $characters), false];
        }

        return ['1'.implode('', $characters), true];
    }
}
