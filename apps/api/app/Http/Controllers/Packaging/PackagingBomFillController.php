<?php

namespace App\Http\Controllers\Packaging;

use App\Exceptions\Domain\EngineException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Packaging\UpdatePackagingBomFillRequest;
use App\Models\PackagingBom;
use App\Services\Packaging\PackagingBomFillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class PackagingBomFillController extends Controller
{
    public function __construct(private PackagingBomFillService $fillService) {}

    /** JSON: the engine's actual fill, its mL and g, and the headspace check for the saved fill spec, or what it lacks. */
    public function show(PackagingBom $bom): JsonResponse
    {
        try {
            return response()->json($this->fillService->preview($bom));
        } catch (EngineException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    public function update(UpdatePackagingBomFillRequest $request, PackagingBom $bom): RedirectResponse
    {
        $this->fillService->save($bom, $request->fillData());

        return back()->with('success', __('packaging.bom.fill.saved'));
    }
}
