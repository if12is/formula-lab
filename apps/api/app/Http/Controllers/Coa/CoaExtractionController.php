<?php

namespace App\Http\Controllers\Coa;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coa\ConfirmCoaExtractionRequest;
use App\Http\Requests\Coa\RejectCoaExtractionRequest;
use App\Http\Requests\Coa\StoreCoaDocumentRequest;
use App\Models\CoaExtraction;
use App\Models\TradeMaterial;
use App\Services\Coa\CoaExtractionDetailService;
use App\Services\Coa\CoaExtractionListService;
use App\Services\Coa\CoaExtractionService;
use App\Support\Assistant\AssistantSessionKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** P-05: certificates of analysis read by the model, and the review screen where a person confirms, edits or rejects each value before anything is saved. */
class CoaExtractionController extends Controller
{
    public function __construct(
        private CoaExtractionListService $listService,
        private CoaExtractionDetailService $detailService,
        private CoaExtractionService $extractionService,
        private AssistantSessionKey $sessionKey,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Coa/Index', [
            'list' => $this->listService->list($request, route('materials.search', [], false)),
            // S-11: the intake page sends the person here with the material of a received lot already chosen.
            'uploadPreset' => $this->uploadPreset($request),
            'upload' => [
                'url' => route('coa.store', [], false),
                'materialSearchUrl' => route('materials.search', [], false),
                'accept' => '.'.implode(',.', (array) config('coa.file.mimes')),
                'maxMb' => round((int) config('coa.file.max_kb') / 1024, 1),
            ],
        ]);
    }

    /** @return array{trade_material_id: string, label: string, lot: string|null}|null */
    private function uploadPreset(Request $request): ?array
    {
        $id = (string) $request->query('trade_material_id', '');
        if (! $request->boolean('upload') || ! Str::isUuid($id)) {
            return null;
        }
        $material = TradeMaterial::query()->find($id);

        $lot = trim(mb_substr((string) $request->query('lot', ''), 0, 100));

        return $material === null ? null : ['trade_material_id' => (string) $material->getKey(), 'label' => $material->trade_name, 'lot' => $lot === '' ? null : $lot];
    }

    public function store(StoreCoaDocumentRequest $request): RedirectResponse
    {
        try {
            $extraction = $this->extractionService->extract($request->file('file'), TradeMaterial::query()->findOrFail($request->validated('trade_material_id')), $request->user()?->getKey(), $this->sessionKey->for($request), $request->validated('expected_lot_no'));
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('coa.show', $extraction)->with('success', __('coa.extracted'));
    }

    public function show(CoaExtraction $extraction): InertiaResponse
    {
        return Inertia::render('Coa/Show', $this->detailService->page($extraction));
    }

    /** The original certificate, streamed inline from the private disk for the side-by-side review. */
    public function file(CoaExtraction $extraction): StreamedResponse
    {
        $disk = Storage::disk((string) config('coa.disk'));
        abort_unless($disk->exists($extraction->file_path), 404);

        return $disk->response($extraction->file_path, $extraction->file_name, ['Content-Type' => $extraction->file_mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    public function confirm(ConfirmCoaExtractionRequest $request, CoaExtraction $extraction): RedirectResponse
    {
        try {
            $this->extractionService->confirm($extraction, $request->confirmation(), $request->decisions(), $request->user()?->getKey());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('coa.show', $extraction)->with('success', __('coa.confirmed'));
    }

    public function reject(RejectCoaExtractionRequest $request, CoaExtraction $extraction): RedirectResponse
    {
        try {
            $this->extractionService->reject($extraction, $request->validated('reason'), $request->user()?->getKey());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('coa.show', $extraction)->with('success', __('coa.rejected'));
    }
}
