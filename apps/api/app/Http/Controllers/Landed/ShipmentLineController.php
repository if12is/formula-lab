<?php

namespace App\Http\Controllers\Landed;

use App\Exceptions\Domain\ShipmentException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landed\StoreShipmentLineRequest;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Services\Landed\ShipmentService;
use Illuminate\Http\RedirectResponse;

class ShipmentLineController extends Controller
{
    public function __construct(private ShipmentService $shipmentService) {}

    public function store(StoreShipmentLineRequest $request, Shipment $shipment): RedirectResponse
    {
        $this->shipmentService->addLine($shipment, $request->lineData());

        return back()->with('success', __('landed.line.added'));
    }

    public function update(StoreShipmentLineRequest $request, Shipment $shipment, ShipmentLine $line): RedirectResponse
    {
        try {
            $this->shipmentService->changeLine($shipment, $line, $request->lineData());
        } catch (ShipmentException $exception) {
            return back()->withErrors(['trade_material_id' => $exception->getMessage()]);
        }

        return back()->with('success', __('landed.line.updated'));
    }

    public function destroy(Shipment $shipment, ShipmentLine $line): RedirectResponse
    {
        try {
            $this->shipmentService->removeLine($shipment, $line);
        } catch (ShipmentException $exception) {
            return back()->withErrors(['line' => $exception->getMessage()]);
        }

        return back()->with('success', __('landed.line.removed'));
    }
}
