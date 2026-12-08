<?php

namespace Tests\Concerns;

use App\Services\License\PlanCatalog;
use App\Support\License\License;
use App\Support\License\LicenseSigner;
use Carbon\CarbonImmutable;

/** Issues licenses with a throwaway Ed25519 key pair and installs them where the app reads them (a temp file, never the repository). */
trait IssuesTestLicenses
{
    /** @var array{public: string, secret: string}|null */
    private ?array $licenseKeys = null;

    /** @return array{public: string, secret: string} */
    protected function licenseKeys(): array
    {
        return $this->licenseKeys ??= LicenseSigner::generateKeyPair();
    }

    /** @param  list<string>  $features */
    protected function signedLicense(string $plan = 'professional', ?array $features = null, string $issuedAt = '2026-12-01T00:00:00Z', string $expiresAt = '2027-12-01T00:00:00Z', string $tenant = 'Acme', ?string $device = null, ?string $secret = null, ?string $tenantId = null): string
    {
        $features ??= array_values(array_unique([...app(PlanCatalog::class)->featuresOfPlan($plan)]));

        return (new LicenseSigner)->sign(
            new License($tenant, $plan, $features, CarbonImmutable::parse($issuedAt), CarbonImmutable::parse($expiresAt), $device, $tenantId),
            $secret ?? $this->licenseKeys()['secret'],
        );
    }

    /** Turns enforcement on, trusts the test public key and installs the given license text (null = no file). */
    protected function installLicense(?string $contents, bool $enforce = true): void
    {
        $path = sys_get_temp_dir().'/fl-license-test-'.bin2hex(random_bytes(4)).'.lic';
        if ($contents !== null) {
            file_put_contents($path, $contents);
            $this->beforeApplicationDestroyed(fn () => @unlink($path));
        }

        config([
            'license.enforce' => $enforce,
            'license.public_key' => base64_encode($this->licenseKeys()['public']),
            'license.path' => $path,
            'license.tenant' => null,
            'license.tenant_id' => null,
            'license.device_id' => null,
        ]);
    }
}
