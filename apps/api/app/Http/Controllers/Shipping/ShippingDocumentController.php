<?php

namespace App\Http\Controllers\Shipping;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shipping\ConfirmShippingDocumentRequest;
use App\Http\Requests\Shipping\RejectShippingDocumentRequest;
use App\Http\Requests\Shipping\StoreShippingDocumentRequest;
use App\Models\ShippingDocumentExtraction;
use App\Services\Shipping\ShippingDocumentDetailService;
use App\Services\Shipping\ShippingDocumentListService;
use App\Services\Shipping\ShippingDocumentService;
use App\Support\Assistant\AssistantSessionKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** P-12: supplier invoices and bills of lading read by the model into a DRAFT shipment, and the review screen where a person confirms every row before a shipment exists. */
class ShippingDocumentController extends Controller
{
    public function __construct(
        private ShippingDocumentListService $listService,
        private ShippingDocumentDetailService $detailService,
        private ShippingDocumentService $documentService,
        private AssistantSessionKey $sessionKey,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('ShippingDocuments/Index', [
            'list' => $this->listService->list($request),
            'upload' => [
                'url' => route('shipping-documents.store', [], false),
                'accept' => '.'.implode(',.', (array) config('shipping_documents.file.mimes')),
                'maxMb' => round((int) config('shipping_documents.file.max_kb') / 1024, 1),
            ],
        ]);
    }

    public function store(StoreShippingDocumentRequest $request): RedirectResponse
    {
        try {
            $extraction = $this->documentService->extract($request->file('file'), $request->user()?->getKey(), $this->sessionKey->for($request));
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('shipping-documents.show', $extraction)->with('success', __('ship_docs.extracted'));
    }

    public function show(ShippingDocumentExtraction $extraction): InertiaResponse
    {
        return Inertia::render('ShippingDocuments/Show', $this->detailService->page($extraction));
    }

    /** The original document, streamed inline from the private disk for the side-by-side review. */
    public function file(ShippingDocumentExtraction $extraction): StreamedResponse
    {
        $disk = Storage::disk((string) config('shipping_documents.disk'));
        abort_unless($disk->exists($extraction->file_path), 404);

        return $disk->response($extraction->file_path, $extraction->file_name, ['Content-Type' => $extraction->file_mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    public function confirm(ConfirmShippingDocumentRequest $request, ShippingDocumentExtraction $extraction): RedirectResponse
    {
        try {
            $shipmentId = $this->documentService->confirm($extraction, $request->shipmentHeader(), $request->shipmentLines(), $request->shipmentCharges(), $request->user()?->getKey());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        // The shipment screen shows the engine's landed cost of what was just confirmed (or what it still lacks).
        return redirect()->route('shipments.show', $shipmentId)->with('success', __('ship_docs.confirmed'));
    }

    public function reject(RejectShippingDocumentRequest $request, ShippingDocumentExtraction $extraction): RedirectResponse
    {
        try {
            $this->documentService->reject($extraction, $request->validated('reason'), $request->user()?->getKey());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('shipping-documents.show', $extraction)->with('success', __('ship_docs.rejected'));
    }
}
