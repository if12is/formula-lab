<?php

namespace App\Support\License;

/** What the current install may use: whether the plan is enforced at all, under which plan, with which features, and why. */
final readonly class PlanAccess
{
    /**
     * @param  list<string>  $features
     */
    public function __construct(
        public bool $enforced,
        public string $plan,
        public array $features,
        public LicenseCheck $check,
        public bool $fromLicense,
    ) {}

    public function allows(string $feature): bool
    {
        return ! $this->enforced || in_array($feature, $this->features, true);
    }
}
