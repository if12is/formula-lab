<?php

namespace App\Exceptions\Domain;

use App\Enums\Landed\PriceBasis;

/** Thrown when COSTING_DEFAULT_PRICE_BASIS names no known price basis (F-13). The message comes from lang/{ar,en}/landed.php. */
class PriceBasisConfigException extends BusinessRuleViolationException
{
    public static function invalid(string $value): self
    {
        return new self(__('landed.exceptions.invalid_default_price_basis', ['value' => $value, 'allowed' => implode(', ', PriceBasis::values())]));
    }
}
