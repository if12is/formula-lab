<?php

namespace App\Services\License;

use App\Actions\License\IssueLicenseAction;
use App\Exceptions\Domain\LicenseException;
use App\Support\License\LicenseSigner;

/** Owner side: key pair generation and issuing. The private key is only ever read from, or written to, a path outside the repository. */
final class LicenseIssuingService
{
    public function __construct(private readonly IssueLicenseAction $issue) {}

    /**
     * Writes a new key pair: the secret key to `$secretKeyPath` (mode 0600, never overwritten), the public key returned for LICENSE_PUBLIC_KEY.
     *
     * @return string the public key, base64
     *
     * @throws LicenseException
     */
    public function generateKeyPair(string $secretKeyPath): string
    {
        if (file_exists($secretKeyPath)) {
            throw LicenseException::keyFileExists($secretKeyPath);
        }

        $pair = LicenseSigner::generateKeyPair();
        file_put_contents($secretKeyPath, base64_encode($pair['secret'])."\n");
        chmod($secretKeyPath, 0600);

        return base64_encode($pair['public']);
    }

    /**
     * @param  list<string>|null  $features
     * @return string the license file text
     *
     * @throws LicenseException
     */
    public function issue(?string $privateKeyPath, string $tenant, string $plan, string $issuedAt, string $expiresAt, ?array $features = null, ?string $device = null, ?string $tenantId = null): string
    {
        return ($this->issue)($this->secretKey($privateKeyPath), $tenant, $plan, $issuedAt, $expiresAt, $features, $device, $tenantId);
    }

    /** @throws LicenseException */
    private function secretKey(?string $path): string
    {
        if ($path === null || $path === '') {
            throw LicenseException::noPrivateKey();
        }

        $text = is_file($path) ? file_get_contents($path) : false;
        $raw = $text === false ? false : base64_decode(trim($text), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw LicenseException::privateKeyUnreadable($path);
        }

        return $raw;
    }
}
