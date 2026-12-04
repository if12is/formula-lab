<?php

namespace App\Exceptions\Domain;

/** Thrown when a desktop snapshot cannot be produced as asked (S-09 / D-08). */
class DesktopExportException extends BusinessRuleViolationException
{
    public static function schemaUnreadable(string $path): self
    {
        return new self(__('desktop.errors.schema_unreadable', ['path' => $path]));
    }

    public static function unknownTenant(string $tenantId): self
    {
        return new self(__('desktop.errors.unknown_tenant', ['tenant' => $tenantId]));
    }

    public static function outExists(string $path): self
    {
        return new self(__('desktop.errors.out_exists', ['path' => $path]));
    }

    public static function tenantMissing(): self
    {
        return new self(__('desktop.errors.tenant_missing'));
    }
}
