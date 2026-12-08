<?php

namespace App\Support\License;

use Carbon\CarbonImmutable;

/** Owner side: signs a license with the Ed25519 secret key (libsodium sign_detached). Nothing here reads the clock: the dates are passed in. */
final class LicenseSigner
{
    /** @return array{public: string, secret: string} raw key bytes */
    public static function generateKeyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return ['public' => sodium_crypto_sign_publickey($pair), 'secret' => sodium_crypto_sign_secretkey($pair)];
    }

    /** @param  string  $secretKey  the 64 raw bytes of the Ed25519 secret key */
    public function sign(License $license, string $secretKey): string
    {
        $claims = $license->toArray();
        if ($claims['device'] === null) {
            unset($claims['device']);
        }
        if ($claims['tenant_id'] === null) {
            unset($claims['tenant_id']);
        }
        ksort($claims);
        $payload = json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return json_encode([
            'format' => LicenseFormat::FORMAT,
            'version' => LicenseFormat::VERSION,
            'alg' => LicenseFormat::ALGORITHM,
            'payload' => LicenseFormat::encode($payload),
            'signature' => LicenseFormat::encode(sodium_crypto_sign_detached($payload, $secretKey)),
        ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
    }

    public static function parseDate(string $value): ?CarbonImmutable
    {
        if (preg_match(LicenseFormat::DATE_PATTERN, $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat(LicenseFormat::DATE_FORMAT, $value, 'UTC');

        return $date !== false && $date->utc()->format(LicenseFormat::DATE_FORMAT) === $value ? $date : null;
    }
}
