<?php

namespace App\Http\Controllers\Landed;

use App\Exceptions\Domain\ShipmentException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landed\StoreShipmentChargeRequest;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Services\Landed\ShipmentService;
use Illuminate\Http\RedirectResponse;

class ShipmentChargeController extends Controller
{
    public function __construct(private ShipmentService $shipmentService) {}

    public function store(StoreShipmentChargeRequest $request, Shipment $shipment): RedirectResponse
    {
        $this->shipmentService->addCharge($shipment, $request->chargeData());

        return back()->with('success', __('landed.charge.added'));
    }

    public function update(StoreShipmentChargeRequest $request, Shipment $shipment, ShipmentCharge $charge): RedirectResponse
    {
        try {
            $this->shipmentService->changeCharge($shipment, $charge, $request->chargeData());
        } catch (ShipmentException $exception) {
            return back()->withErrors(['type' => $exception->getMessage()]);
        }

        return back()->with('success', __('landed.charge.updated'));
    }

    public function destroy(Shipment $shipment, ShipmentCharge $charge): RedirectResponse
    {
        try {
            $this->shipmentService->removeCharge($shipment, $charge);
        } catch (ShipmentException $exception) {
            return back()->withErrors(['charge' => $exception->getMessage()]);
        }

        return back()->with('success', __('landed.charge.removed'));
    }
}
