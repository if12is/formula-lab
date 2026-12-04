<?php

namespace App\Exceptions\Domain;

/** Thrown when a certificate cannot be linked to an intake line or a draft shipment cannot be made from a purchase (S-11). Messages come from lang/{ar,en}/landed.php. */
class IntakeException extends BusinessRuleViolationException
{
    public static function lineNotLinkedToMaterial(): self
    {
        return new self(__('landed.exceptions.line_not_linked_to_material'));
    }

    public static function certificateOfAnotherMaterial(): self
    {
        return new self(__('landed.exceptions.certificate_of_another_material'));
    }

    public static function shipmentAlreadyRecorded(string $reference): self
    {
        return new self(__('landed.exceptions.shipment_already_recorded', ['reference' => $reference]));
    }

    public static function currencyNotSupported(string $currency): self
    {
        return new self(__('landed.exceptions.draft_currency_not_supported', ['currency' => $currency]));
    }
}
