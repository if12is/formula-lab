<?php

namespace App\Exceptions\Domain;

/** Thrown by the owner-side license tooling when a license cannot be issued as asked (U-09). */
class LicenseException extends BusinessRuleViolationException
{
    public static function noPrivateKey(): self
    {
        return new self(__('license.errors.no_private_key'));
    }

    public static function privateKeyUnreadable(string $path): self
    {
        return new self(__('license.errors.private_key_unreadable', ['path' => $path]));
    }

    public static function unknownPlan(string $plan): self
    {
        return new self(__('license.errors.unknown_plan', ['plan' => $plan]));
    }

    public static function unknownFeature(string $feature): self
    {
        return new self(__('license.errors.unknown_feature', ['feature' => $feature]));
    }

    public static function invalidDate(string $field, string $value): self
    {
        return new self(__('license.errors.invalid_date', ['field' => $field, 'value' => $value]));
    }

    public static function expiryNotAfterIssue(): self
    {
        return new self(__('license.errors.expiry_not_after_issue'));
    }

    public static function emptyTenant(): self
    {
        return new self(__('license.errors.empty_tenant'));
    }

    public static function invalidTenantId(string $value): self
    {
        return new self(__('license.errors.invalid_tenant_id', ['value' => $value]));
    }

    public static function keyFileExists(string $path): self
    {
        return new self(__('license.errors.key_file_exists', ['path' => $path]));
    }
}
