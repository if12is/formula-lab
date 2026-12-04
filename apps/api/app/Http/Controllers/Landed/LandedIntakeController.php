<?php

namespace App\Http\Controllers\Landed;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landed\LinkPurchaseLineCoaRequest;
use App\Services\Landed\IntakeActionsService;
use App\Services\Landed\IntakeDetailService;
use App\Services\Landed\IntakeListService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** S-11: the Sanad purchases at intake with their landed cost and the certificates of analysis of their lots. Read-only: purchases live in Sanad. */
class LandedIntakeController extends Controller
{
    public function __construct(
        private IntakeListService $listService,
        private IntakeDetailService $detailService,
        private IntakeActionsService $actions,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Landed/Intake/Index', ['list' => $this->listService->list($request)]);
    }

    public function show(string $purchase): InertiaResponse
    {
        return Inertia::render('Landed/Intake/Show', $this->detailService->page($purchase) ?? abort(404));
    }

    /** JSON for the certificate selector of one line: [{ value, label, description }] (the line's material's certificates). */
    public function coaOptions(Request $request, string $line): JsonResponse
    {
        return response()->json($this->actions->options($line, trim((string) $request->query('q', ''))) ?? abort(404));
    }

    /** A person ties a certificate to a line (recorded with who, when and why). */
    public function linkCoa(LinkPurchaseLineCoaRequest $request, string $line): RedirectResponse
    {
        try {
            $link = $this->actions->linkCertificate($line, $request->validated('coa_extraction_id'), $request->validated('reason'), $request->user()?->getKey());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        abort_if($link === null, 404);

        return back()->with('success', __('landed.intake.link.saved'));
    }

    /** The draft of a shipment for the purchase (header only); the person fills it in on its own page. */
    public function draftShipment(string $purchase): RedirectResponse
    {
        try {
            $shipment = $this->actions->draftShipment($purchase);
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        abort_if($shipment === null, 404);

        return redirect()->route('shipments.show', $shipment)->with('success', __('landed.intake.draft.created'));
    }
}
