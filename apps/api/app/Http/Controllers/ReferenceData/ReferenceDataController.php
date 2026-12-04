<?php

namespace App\Http\Controllers\ReferenceData;

use App\Enums\ReferenceData\ReferenceView;
use App\Http\Controllers\Controller;
use App\Services\ReferenceData\ReferenceDataPageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** E-01 / E-07 / E-13: read-only browser of the imported CosIng annexes, IFRA standards and IFRA categories. Nothing here writes: imports run from the command line. */
class ReferenceDataController extends Controller
{
    public function __construct(private ReferenceDataPageService $page) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('reference-data.show', ['view' => ReferenceView::Cosing->value]);
    }

    public function show(Request $request, ReferenceView $view): InertiaResponse
    {
        return Inertia::render('ReferenceData/Index', $this->page->page($request, $view));
    }
}
