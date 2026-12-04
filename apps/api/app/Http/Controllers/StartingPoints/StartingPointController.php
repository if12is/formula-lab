<?php

namespace App\Http\Controllers\StartingPoints;

use App\Exceptions\Domain\StartingFormulaNotUsableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StartingPoints\UseStartingFormulaRequest;
use App\Models\StartingFormula;
use App\Services\StartingPoints\StartingFormulaUseService;
use App\Services\StartingPoints\StartingPointListService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class StartingPointController extends Controller
{
    public function __construct(
        private StartingPointListService $listService,
        private StartingFormulaUseService $useService,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('StartingPoints/Index', $this->listService->page($request));
    }

    /** Starts a DRAFT formula from a suggestion; a role with no material stays missing, never zero. */
    public function use(UseStartingFormulaRequest $request, StartingFormula $startingFormula): RedirectResponse
    {
        try {
            $created = $this->useService->use($startingFormula, $request->startingData(), $request->user());
        } catch (StartingFormulaNotUsableException $exception) {
            return back()->withErrors(['starting_formula' => $exception->getMessage()])->withInput();
        }

        $redirect = redirect()
            ->route('formulas.versions.edit', [$created['formula'], $created['version']->version])
            ->with('success', __('starting_points.used'));

        if ($created['unmapped_roles'] !== []) {
            $redirect->with('warning', __('starting_points.used_unmapped', [
                'roles' => implode(__('starting_points.list_separator'), array_map(fn (string $role): string => __("families.roles.{$role}"), $created['unmapped_roles'])),
                'total' => $created['mapped_total'],
            ]));
        }

        return $redirect;
    }
}
