<?php

namespace App\Support\Auth;

use InvalidArgumentException;

/**
 * Time-based one-time passwords, RFC 6238 on top of the HOTP truncation of RFC 4226, with base32 secrets (RFC 4648) as authenticator apps expect.
 * No dependency: it is a page of arithmetic, and tests/Unit/Auth/TotpTest.php runs the RFC's own test vectors. SHA-1, six digits and thirty seconds are
 * what every authenticator app understands, so they are the defaults; nothing here is a business number.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A fresh secret of `$bytes` random bytes (20 = 160 bits, the size RFC 4226 recommends), base32 without padding. */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function base32Encode(string $raw): string
    {
        $bits = '';
        foreach (str_split($raw) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    /** @throws InvalidArgumentException For a character outside the base32 alphabet. */
    public static function base32Decode(string $encoded): string
    {
        $clean = strtoupper(str_replace([' ', '-', '='], '', $encoded));
        $bits = '';
        foreach (str_split($clean) as $char) {
            $value = strpos(self::ALPHABET, $char);
            if ($value === false) {
                throw new InvalidArgumentException('Not a base32 character.');
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }

        $raw = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $raw .= chr(bindec($byte));
            }
        }

        return $raw;
    }

    /** The time step (counter) a Unix timestamp falls in. */
    public static function counterAt(int $timestamp, int $period = 30): int
    {
        return intdiv($timestamp, $period);
    }

    /** The code of one counter value: HMAC, dynamic truncation (RFC 4226 section 5.3), the last `$digits` digits. */
    public static function code(string $secret, int $counter, int $digits = 6, string $algorithm = 'sha1'): string
    {
        $hash = hash_hmac($algorithm, pack('J', $counter), self::base32Decode($secret), true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * The counter whose code equals `$code` within `$window` steps either side of the timestamp (clock drift), or null. Compared in constant time.
     * The caller refuses a counter that is not newer than the last accepted one, so a code works once.
     */
    public static function matchingCounter(string $secret, string $code, int $timestamp, int $window = 1, int $digits = 6, int $period = 30, string $algorithm = 'sha1'): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (strlen($code) !== $digits || ! ctype_digit($code)) {
            return null;
        }

        $current = self::counterAt($timestamp, $period);
        $found = null;
        for ($counter = $current - $window; $counter <= $current + $window; $counter++) {
            if (hash_equals(self::code($secret, $counter, $digits, $algorithm), $code)) {
                $found = $counter;
            }
        }

        return $found;
    }

    /** The otpauth:// link an authenticator app reads from the QR code (Key URI format). */
    public static function uri(string $secret, string $account, string $issuer, int $digits = 6, int $period = 30): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?%s',
            rawurlencode($issuer),
            rawurlencode($account),
            http_build_query(['secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => $digits, 'period' => $period], '', '&', PHP_QUERY_RFC3986),
        );
    }
}
