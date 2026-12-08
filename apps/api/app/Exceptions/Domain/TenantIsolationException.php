<?php

namespace App\Exceptions\Domain;

/** Thrown when a write would reach across tenants (U-04): another tenant's row, a shared row by a tenant that does not own the catalogue, a row moved between tenants. */
class TenantIsolationException extends BusinessRuleViolationException
{
    public static function foreignRow(string $table): self
    {
        return new self(__('exceptions.tenant_foreign_row', ['table' => $table]));
    }

    public static function sharedRow(string $table): self
    {
        return new self(__('exceptions.tenant_shared_row', ['table' => $table]));
    }

    public static function moveRow(string $table): self
    {
        return new self(__('exceptions.tenant_move_row', ['table' => $table]));
    }
}
