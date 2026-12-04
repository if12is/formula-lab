<?php

namespace App\Exceptions\Domain;

/** Thrown when config/compliance_reference.php names a percent basis the engine does not know, so no limit is compared on a guess (N-03). */
class ReferenceSettingsException extends BusinessRuleViolationException
{
    public static function unknownBasis(string $setting, string $value, string $allowed): self
    {
        return new self(__('compliance.reference.exceptions.unknown_basis', ['setting' => $setting, 'value' => $value, 'allowed' => $allowed]));
    }
}
