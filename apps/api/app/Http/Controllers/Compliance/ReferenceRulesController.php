<?php

namespace App\Http\Controllers\Compliance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Compliance\ReferenceRowsRequest;
use App\Services\Compliance\ReferenceCoverageService;
use App\Services\Compliance\ReferenceRowsService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** N-03 / M-05 / N-10: the imported CosIng and IFRA rows as the compliance engine reads them, and how much of them it can enforce. */
class ReferenceRulesController extends Controller
{
    public function __construct(private ReferenceRowsService $rows, private ReferenceCoverageService $coverage) {}

    /** The rows whose CAS numbers are in a formula, for the browser to screen it with the engine. */
    public function rows(ReferenceRowsRequest $request): JsonResponse
    {
        return response()->json($this->rows->forCas($request->casNumbers()));
    }

    public function coverage(): InertiaResponse
    {
        return Inertia::render('Compliance/ReferenceCoverage', ['coverage' => $this->coverage->summary()]);
    }
}
