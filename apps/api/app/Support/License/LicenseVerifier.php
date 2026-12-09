<?php

namespace App\Support\License;

use App\Enums\License\LicenseStatus;
use Carbon\CarbonImmutable;

/**
 * Offline verification: the license text, the owner's PUBLIC key, and "now" (passed in, never read here). The signature is checked first and
 * over the raw payload bytes; only a payload that verified is parsed, so nothing unsigned ever reaches the claims.
 */
final class LicenseVerifier
{
    /**
     * @param  string|null  $contents  the license file text
     * @param  string|null  $publicKeyBase64  the 32-byte Ed25519 public key, base64
     * @param  list<string>  $knownPlans  plan keys of config/plans.php
     * @param  string|null  $expectedTenant  the tenant this install belongs to, or null to skip the check
     * @param  string|null  $deviceId  the id of this device, or null when it has none
     * @param  string|null  $expectedTenantId  the stable id of this install's tenant; checked against a licence that carries `tenant_id` (which then needs no name match)
     * @param  CarbonImmutable|null  $highWater  the latest time this install has seen (stored by the caller); a `now` more than $clockToleranceHours before it means the clock was set back
     * @param  int  $clockToleranceHours  hours of set-back tolerated below $highWater
     */
    public function verify(?string $contents, ?string $publicKeyBase64, CarbonImmutable $now, array $knownPlans, ?string $expectedTenant = null, ?string $deviceId = null, ?string $expectedTenantId = null, ?CarbonImmutable $highWater = null, int $clockToleranceHours = 24): LicenseCheck
    {
        if ($contents === null || trim($contents) === '') {
            return new LicenseCheck(LicenseStatus::Missing);
        }

        $publicKey = $this->publicKey($publicKeyBase64);
        if ($publicKey === null) {
            return new LicenseCheck(LicenseStatus::NoPublicKey);
        }

        $envelope = json_decode($contents, true);
        if (! is_array($envelope)
            || ($envelope['format'] ?? null) !== LicenseFormat::FORMAT
            || ($envelope['version'] ?? null) !== LicenseFormat::VERSION
            || ($envelope['alg'] ?? null) !== LicenseFormat::ALGORITHM
            || ! is_string($envelope['payload'] ?? null)
            || ! is_string($envelope['signature'] ?? null)) {
            return new LicenseCheck(LicenseStatus::Unreadable);
        }

        $payload = LicenseFormat::decode($envelope['payload']);
        $signature = LicenseFormat::decode($envelope['signature']);
        if ($payload === null || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return new LicenseCheck(LicenseStatus::Unreadable);
        }

        if (! sodium_crypto_sign_verify_detached($signature, $payload, $publicKey)) {
            return new LicenseCheck(LicenseStatus::BadSignature);
        }

        $license = $this->claims($payload);
        if ($license === null) {
            return new LicenseCheck(LicenseStatus::Unreadable);
        }

        return new LicenseCheck($this->statusOf($license, $now, $knownPlans, $expectedTenant, $deviceId, $expectedTenantId, $highWater, $clockToleranceHours), $license);
    }

    /** @param  list<string>  $knownPlans */
    private function statusOf(License $license, CarbonImmutable $now, array $knownPlans, ?string $expectedTenant, ?string $deviceId, ?string $expectedTenantId, ?CarbonImmutable $highWater, int $clockToleranceHours): LicenseStatus
    {
        return match (true) {
            ! in_array($license->plan, $knownPlans, true) => LicenseStatus::UnknownPlan,
            ! $license->isNameOnly() && $expectedTenantId !== null && $expectedTenantId !== $license->tenantId => LicenseStatus::WrongTenant,
            $license->isNameOnly() && $expectedTenant !== null && $expectedTenant !== $license->tenant => LicenseStatus::WrongTenant,
            $license->device !== null && $license->device !== $deviceId => LicenseStatus::WrongDevice,
            $now->lt($license->issuedAt) => LicenseStatus::NotYetValid,
            $now->gte($license->expiresAt) => LicenseStatus::Expired,
            $highWater !== null && $now->lt($highWater->subHours($clockToleranceHours)) => LicenseStatus::ClockRolledBack,
            default => LicenseStatus::Valid,
        };
    }

    private function claims(string $payload): ?License
    {
        $data = json_decode($payload, true);
        if (! is_array($data)
            || ! is_string($data['tenant'] ?? null) || $data['tenant'] === ''
            || ! is_string($data['plan'] ?? null)
            || ! is_array($data['features'] ?? null) || array_filter($data['features'], 'is_string') !== $data['features']
            || ! is_string($data['issued_at'] ?? null) || ! is_string($data['expires_at'] ?? null)
            || (isset($data['device']) && ! is_string($data['device']))
            || (isset($data['tenant_id']) && (! is_string($data['tenant_id']) || $data['tenant_id'] === ''))) {
            return null;
        }

        $issued = LicenseSigner::parseDate($data['issued_at']);
        $expires = LicenseSigner::parseDate($data['expires_at']);
        if ($issued === null || $expires === null) {
            return null;
        }

        return new License($data['tenant'], $data['plan'], array_values($data['features']), $issued, $expires, $data['device'] ?? null, $data['tenant_id'] ?? null);
    }

    private function publicKey(?string $base64): ?string
    {
        if ($base64 === null || trim($base64) === '') {
            return null;
        }

        $raw = base64_decode(trim($base64), true);

        return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? $raw : null;
    }
}
