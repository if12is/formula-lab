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
    ) {}

    public function grants(string $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    /** @return array{tenant: string, plan: string, features: list<string>, issued_at: string, expires_at: string, device: string|null} */
    public function toArray(): array
    {
        return [
            'tenant' => $this->tenant,
            'plan' => $this->plan,
            'features' => $this->features,
            'issued_at' => $this->issuedAt->utc()->format(LicenseFormat::DATE_FORMAT),
            'expires_at' => $this->expiresAt->utc()->format(LicenseFormat::DATE_FORMAT),
            'device' => $this->device,
        ];
    }
}
