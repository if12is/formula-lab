<?php

namespace App\Support\License;

use Carbon\CarbonImmutable;

/** The signed claims of a license. Built only from a payload whose signature was verified, or by the owner-side signer. */
final readonly class License
{
    /**
     * @param  list<string>  $features
     */
    public function __construct(
        public string $tenant,
        public string $plan,
        public array $features,
        public CarbonImmutable $issuedAt,
        public CarbonImmutable $expiresAt,
        public ?string $device = null,
        /** Stable id of the tenant (tenants.id). Absent on licences issued before it existed, which are matched by tenant NAME (deprecated). */
        public ?string $tenantId = null,
    ) {}

    /** A licence without `tenant_id` identifies its tenant by name only (deprecated: a renamed tenant would no longer match). */
    public function isNameOnly(): bool
    {
        return $this->tenantId === null;
    }

    public function grants(string $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    /** @return array{tenant: string, plan: string, features: list<string>, issued_at: string, expires_at: string, device: string|null, tenant_id: string|null} */
    public function toArray(): array
    {
        return [
            'tenant' => $this->tenant,
            'plan' => $this->plan,
            'features' => $this->features,
            'issued_at' => $this->issuedAt->utc()->format(LicenseFormat::DATE_FORMAT),
            'expires_at' => $this->expiresAt->utc()->format(LicenseFormat::DATE_FORMAT),
            'device' => $this->device,
            'tenant_id' => $this->tenantId,
        ];
    }
}
