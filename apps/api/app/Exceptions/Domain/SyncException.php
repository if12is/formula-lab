<?php

namespace App\Exceptions\Domain;

/** Thrown when a sync request or a conflict decision cannot be accepted at all (V-07). Messages come from lang/{ar,en}/sync.php. */
class SyncException extends BusinessRuleViolationException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function licenceMissing(): self
    {
        return new self(__('sync.errors.licence_missing'), 401);
    }

    public static function licenceInvalid(string $statusLabel, int $status = 401): self
    {
        return new self(__('sync.errors.licence_invalid', ['status' => $statusLabel]), $status);
    }

    public static function featureMissing(string $feature): self
    {
        return new self(__('sync.errors.feature_missing', ['feature' => $feature]), 403);
    }

    public static function unknownTenant(): self
    {
        return new self(__('sync.errors.unknown_tenant'), 403);
    }

    public static function ambiguousTenant(): self
    {
        return new self(__('sync.errors.ambiguous_tenant'), 403);
    }

    public static function deviceMissing(): self
    {
        return new self(__('sync.errors.device_missing'), 400);
    }

    public static function tenantMismatch(): self
    {
        return new self(__('sync.errors.tenant_mismatch'), 403);
    }

    public static function deviceMismatch(): self
    {
        return new self(__('sync.errors.device_mismatch'), 403);
    }

    public static function sinceInvalid(): self
    {
        return new self(__('sync.errors.since_invalid'), 409);
    }

    public static function alreadyDecided(): self
    {
        return new self(__('sync.errors.already_decided'), 409);
    }

    public static function hiddenFields(): self
    {
        return new self(__('sync.errors.hidden_fields'), 403);
    }

    public static function mergeInvalid(string $detail): self
    {
        return new self(__('sync.errors.merge_invalid', ['detail' => $detail]), 422);
    }

    public static function notApplicable(string $detail): self
    {
        return new self(__('sync.errors.not_applicable', ['detail' => $detail]), 422);
    }
}
