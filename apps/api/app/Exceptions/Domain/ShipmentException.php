<?php

namespace App\Exceptions\Domain;

/** Thrown when a shipment of the landed-cost overlay cannot be saved or read (G-07). Messages come from lang/{ar,en}/landed.php. */
class ShipmentException extends BusinessRuleViolationException
{
    public static function lineOfAnotherShipment(): self
    {
        return new self(__('landed.exceptions.line_of_another_shipment'));
    }

    public static function chargeOfAnotherShipment(): self
    {
        return new self(__('landed.exceptions.charge_of_another_shipment'));
    }
}
