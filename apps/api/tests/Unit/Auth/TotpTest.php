<?php

namespace Tests\Unit\Auth;

use App\Support\Auth\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** U-08: the RFC 6238 appendix B test vectors (8 digits) for the three hash algorithms, plus the base32 and window rules the login relies on. */
class TotpTest extends TestCase
{
    private const SHA1_SECRET = '12345678901234567890';

    private const SHA256_SECRET = '12345678901234567890123456789012';

    private const SHA512_SECRET = '1234567890123456789012345678901234567890123456789012345678901234';

    /** @return array<string, array{string, string, int, string}> */
    public static function rfcVectors(): array
    {
        return [
            'sha1 t=59' => [self::SHA1_SECRET, 'sha1', 59, '94287082'],
            'sha1 t=1111111109' => [self::SHA1_SECRET, 'sha1', 1111111109, '07081804'],
            'sha1 t=1111111111' => [self::SHA1_SECRET, 'sha1', 1111111111, '14050471'],
            'sha1 t=1234567890' => [self::SHA1_SECRET, 'sha1', 1234567890, '89005924'],
            'sha1 t=2000000000' => [self::SHA1_SECRET, 'sha1', 2000000000, '69279037'],
            'sha1 t=20000000000' => [self::SHA1_SECRET, 'sha1', 20000000000, '65353130'],
            'sha256 t=59' => [self::SHA256_SECRET, 'sha256', 59, '46119246'],
            'sha256 t=1111111109' => [self::SHA256_SECRET, 'sha256', 1111111109, '68084774'],
            'sha256 t=1234567890' => [self::SHA256_SECRET, 'sha256', 1234567890, '91819424'],
            'sha512 t=59' => [self::SHA512_SECRET, 'sha512', 59, '90693936'],
            'sha512 t=1111111109' => [self::SHA512_SECRET, 'sha512', 1111111109, '25091201'],
            'sha512 t=1234567890' => [self::SHA512_SECRET, 'sha512', 1234567890, '93441116'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_it_reproduces_the_rfc_6238_test_vectors(string $ascii, string $algorithm, int $time, string $expected): void
    {
        $secret = Totp::base32Encode($ascii);

        $this->assertSame($expected, Totp::code($secret, Totp::counterAt($time), 8, $algorithm));
    }

    public function test_base32_round_trips_and_matches_the_rfc_4648_vectors(): void
    {
        $this->assertSame('MZXW6YTBOI', Totp::base32Encode('foobar'));
        $this->assertSame('foobar', Totp::base32Decode('MZXW6YTBOI'));
        $this->assertSame('foobar', Totp::base32Decode('mzxw 6ytb-oi=='));

        $secret = Totp::generateSecret();
        $this->assertSame(32, strlen($secret));
        $this->assertSame($secret, Totp::base32Encode(Totp::base32Decode($secret)));
    }

    public function test_base32_refuses_a_character_outside_the_alphabet(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Totp::base32Decode('ABC1');
    }

    public function test_a_six_digit_code_is_the_last_six_digits_of_the_vector(): void
    {
        $secret = Totp::base32Encode(self::SHA1_SECRET);

        $this->assertSame('287082', Totp::code($secret, Totp::counterAt(59)));
    }

    public function test_the_window_accepts_one_step_of_drift_and_no_more_and_reports_the_counter(): void
    {
        $secret = Totp::base32Encode(self::SHA1_SECRET);
        $code = Totp::code($secret, Totp::counterAt(1111111109)); // step 37037036

        $this->assertSame(37037036, Totp::matchingCounter($secret, $code, 1111111109));
        $this->assertSame(37037036, Totp::matchingCounter($secret, $code, 1111111109 + 30));
        $this->assertSame(37037036, Totp::matchingCounter($secret, $code, 1111111109 - 30));
        $this->assertNull(Totp::matchingCounter($secret, $code, 1111111109 + 90));
    }

    public function test_a_code_of_the_wrong_shape_never_matches(): void
    {
        $secret = Totp::base32Encode(self::SHA1_SECRET);

        $this->assertNull(Totp::matchingCounter($secret, '12345', 59));
        $this->assertNull(Totp::matchingCounter($secret, 'abcdef', 59));
        $this->assertSame(1, Totp::matchingCounter($secret, '287 082', 59));
    }

    public function test_the_provisioning_uri_carries_secret_issuer_and_parameters(): void
    {
        $uri = Totp::uri('JBSWY3DPEHPK3PXP', 'amira@example.test', 'Formula Lab');

        $this->assertStringStartsWith('otpauth://totp/Formula%20Lab:amira%40example.test?', $uri);
        $this->assertStringContainsString('secret=JBSWY3DPEHPK3PXP', $uri);
        $this->assertStringContainsString('issuer=Formula%20Lab', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
