<?php

namespace App\Exceptions\Domain;

/** Thrown when the shipped tier profiles hold a figure that does not point at a source, so nothing is loaded. */
class InvalidTierProfilesDataException extends BusinessRuleViolationException
{
    public static function unsourced(string $productType, string $tier, string $field): self
    {
        return new self(__('tiers.exceptions.unsourced_figure', ['product' => $productType, 'tier' => $tier, 'field' => $field]));
    }

    public static function reviewNotSelfReviewed(): self
    {
        return new self(__('tiers.exceptions.not_self_reviewed'));
    }
}
