<?php

namespace App\Http\Controllers\Landed;

use App\Enums\Confidence;
use App\Enums\SourceKind;
use App\Exceptions\Domain\EngineException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landed\StoreShipmentRequest;
use App\Http\Requests\Landed\UpdateShipmentRequest;
use App\Models\Shipment;
use App\Models\TradeMaterial;
use App\Services\Landed\IntakeDetailService;
use App\Services\Landed\MaterialShipmentsService;
use App\Services\Landed\ShipmentCostService;
use App\Services\Landed\ShipmentDetailService;
use App\Services\Landed\ShipmentListService;
use App\Services\Landed\ShipmentService;
use App\Support\Currencies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** G-07 / G-08: the shipments of the landed-cost overlay: their list, the editor of one with the engine's live preview, and its header. */
class ShipmentController extends Controller
{
    public function __construct(
        private ShipmentListService $listService,
        private ShipmentDetailService $detailService,
        private ShipmentCostService $costService,
        private ShipmentService $shipmentService,
        private MaterialShipmentsService $materialShipments,
        private IntakeDetailService $intake,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Landed/Shipments/Index', [
            'list' => $this->listService->list($request),
            // S-11: `?purchase=<uuid>` opens the new-shipment form already linked to that Sanad purchase.
            'prefill' => Str::isUuid((string) $request->query('purchase')) ? $this->intake->shipmentPrefill((string) $request->query('purchase')) : null,
            ...$this->formLookups(),
        ]);
    }

    public function store(StoreShipmentRequest $request): RedirectResponse
    {
        $shipment = $this->shipmentService->create($request->shipmentData());

        return redirect()->route('shipments.show', $shipment)->with('success', __('landed.shipment.created'));
    }

    public function show(Shipment $shipment): InertiaResponse
    {
        return Inertia::render('Landed/Shipments/Show', [
            'shipment' => $this->detailService->shipment($shipment),
            'lines' => $this->detailService->lines($shipment),
            'charges' => $this->detailService->charges($shipment),
            'materialOptions' => $this->detailService->materialOptions(),
            ...$this->detailService->lookups(),
            ...$this->formLookups(),
            'urls' => [
                'sources' => route('sources.search', [], false),
                'sourceStore' => route('sources.store', [], false),
                'cost' => route('shipments.cost', $shipment, false),
                'rates' => route('settings.exchange-rates.index', [], false),
            ],
        ]);
    }

    public function update(UpdateShipmentRequest $request, Shipment $shipment): RedirectResponse
    {
        $this->shipmentService->update($shipment, $request->shipmentData());

        return back()->with('success', __('landed.shipment.updated'));
    }

    public function destroy(Shipment $shipment): RedirectResponse
    {
        $this->shipmentService->delete($shipment);

        return redirect()->route('shipments.index')->with('success', __('landed.shipment.deleted'));
    }

    /** JSON: the engine's landed cost of the saved shipment, or what it lacks. */
    public function cost(Shipment $shipment): JsonResponse
    {
        try {
            return response()->json($this->costService->preview($shipment));
        } catch (EngineException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    /** JSON: the newest shipments of a material with the engine's delivered cost of each (the material page's price area). */
    public function forMaterial(TradeMaterial $material): JsonResponse
    {
        try {
            return response()->json($this->materialShipments->present($material));
        } catch (EngineException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    /** @return array<string, mixed> What the header form needs besides the shipment itself. */
    private function formLookups(): array
    {
        return [
            'currencyOptions' => Currencies::options(),
            'vatOptions' => $this->detailService->lookups()['vatOptions'],
            'confidenceOptions' => Confidence::options(),
            'sourceKindOptions' => SourceKind::selectableOptions(),
            'formUrls' => [
                'sources' => route('sources.search', [], false),
                'sourceStore' => route('sources.store', [], false),
            ],
        ];
    }
}
