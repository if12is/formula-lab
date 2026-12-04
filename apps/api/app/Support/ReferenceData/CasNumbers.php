<?php

namespace App\Support\ReferenceData;

/** CAS registry numbers read out of a source cell that may hold several ("1863-63-4 /2090-05-3 / 582-25-2") or a dash for none. */
final class CasNumbers
{
    /**
     * @return array{numbers: list<string>, invalid_checksums: list<string>}
     */
    public static function read(?string $cell): array
    {
        $numbers = [];
        $invalid = [];

        foreach (preg_split('/[\s,;\/]+/', (string) $cell, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if (preg_match('/^\d{2,7}-\d{2}-\d$/', $token) !== 1 || in_array($token, $numbers, true)) {
                continue;
            }

            $numbers[] = $token;

            if (! self::checksumHolds($token)) {
                $invalid[] = $token;
            }
        }

        return ['numbers' => $numbers, 'invalid_checksums' => $invalid];
    }

    /** The last digit is the sum of the others, each times its position counted from the right, modulo 10. */
    public static function checksumHolds(string $cas): bool
    {
        $digits = str_split(str_replace('-', '', $cas));
        $check = (int) array_pop($digits);
        $sum = 0;

        foreach (array_reverse($digits) as $position => $digit) {
            $sum += ((int) $digit) * ($position + 1);
        }

        return $sum % 10 === $check;
    }
}
