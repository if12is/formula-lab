<?php

namespace App\Services\Landed;

use App\Actions\Landed\CreateShipmentAction;
use App\Actions\Landed\CreateShipmentChargeAction;
use App\Actions\Landed\CreateShipmentLineAction;
use App\Actions\Landed\DeleteShipmentAction;
use App\Actions\Landed\DeleteShipmentChargeAction;
use App\Actions\Landed\DeleteShipmentLineAction;
use App\Actions\Landed\UpdateShipmentAction;
use App\Actions\Landed\UpdateShipmentChargeAction;
use App\Actions\Landed\UpdateShipmentLineAction;
use App\Exceptions\Domain\ShipmentException;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use Illuminate\Support\Facades\DB;

/** The single write path of shipments, their lines and their charges. */
final class ShipmentService
{
    public function __construct(
        private CreateShipmentAction $createShipment,
        private UpdateShipmentAction $updateShipment,
        private DeleteShipmentAction $deleteShipment,
        private CreateShipmentLineAction $createLine,
        private UpdateShipmentLineAction $updateLine,
        private DeleteShipmentLineAction $deleteLine,
        private CreateShipmentChargeAction $createCharge,
        private UpdateShipmentChargeAction $updateCharge,
        private DeleteShipmentChargeAction $deleteCharge,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data): Shipment
    {
        return ($this->createShipment)($data);
    }

    /** @param  array<string, mixed>  $data */
    public function update(Shipment $shipment, array $data): Shipment
    {
        return ($this->updateShipment)($shipment, $data);
    }

    public function delete(Shipment $shipment): void
    {
        DB::transaction(fn () => ($this->deleteShipment)($shipment));
    }

    /** @param  array<string, mixed>  $data */
    public function addLine(Shipment $shipment, array $data): ShipmentLine
    {
        return ($this->createLine)($shipment, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ShipmentException When the line is not of this shipment.
     */
    public function changeLine(Shipment $shipment, ShipmentLine $line, array $data): ShipmentLine
    {
        if ($line->shipment_id !== $shipment->getKey()) {
            throw ShipmentException::lineOfAnotherShipment();
        }

        return ($this->updateLine)($line, $data);
    }

    /** @throws ShipmentException When the line is not of this shipment. */
    public function removeLine(Shipment $shipment, ShipmentLine $line): void
    {
        if ($line->shipment_id !== $shipment->getKey()) {
            throw ShipmentException::lineOfAnotherShipment();
        }

        ($this->deleteLine)($line);
    }

    /** @param  array<string, mixed>  $data */
    public function addCharge(Shipment $shipment, array $data): ShipmentCharge
    {
        return ($this->createCharge)($shipment, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ShipmentException When the charge is not of this shipment.
     */
    public function changeCharge(Shipment $shipment, ShipmentCharge $charge, array $data): ShipmentCharge
    {
        if ($charge->shipment_id !== $shipment->getKey()) {
            throw ShipmentException::chargeOfAnotherShipment();
        }

        return ($this->updateCharge)($charge, $data);
    }

    /** @throws ShipmentException When the charge is not of this shipment. */
    public function removeCharge(Shipment $shipment, ShipmentCharge $charge): void
    {
        if ($charge->shipment_id !== $shipment->getKey()) {
            throw ShipmentException::chargeOfAnotherShipment();
        }

        ($this->deleteCharge)($charge);
    }
}
