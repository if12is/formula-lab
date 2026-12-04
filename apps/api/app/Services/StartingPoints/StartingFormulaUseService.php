<?php

namespace App\Services\StartingPoints;

use App\Actions\StartingPoints\BuildStartingDraftAction;
use App\Exceptions\Domain\EngineException;
use App\Exceptions\Domain\StartingFormulaNotUsableException;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\StartingFormula;
use App\Models\User;
use App\Services\Formula\FormulaService;

/**
 * Starts a DRAFT formula from a suggested starting formula. The person maps each role to a real material of theirs; the engine builds the
 * draft lines, and a role with no material is not a line and not a zero: it comes back in `unmapped_roles` and the editor shows the draft
 * honestly short of 100. The formula links to its family and to the suggestion, stays a draft and is never approved here.
 */
final class StartingFormulaUseService
{
    public function __construct(
        private BuildStartingDraftAction $buildDraft,
        private FormulaService $formulaService,
    ) {}

    /**
     * @param  array{code: string, name: string, tier?: string|null, map: array<string, string|null>}  $data
     * @return array{formula: Formula, version: FormulaVersion, unmapped_roles: list<string>, mapped_total: string}
     *
     * @throws StartingFormulaNotUsableException When the suggestion cannot become a draft.
     * @throws EngineException When the engine cannot answer.
     */
    public function use(StartingFormula $formula, array $data, ?User $user = null): array
    {
        $draft = ($this->buildDraft)($formula, $data['map']);
        $family = $formula->family;

        $created = $this->formulaService->create([
            'code' => $data['code'],
            'name' => $data['name'],
            'product_type' => $family->code,
            'product_family_id' => $family->getKey(),
            // The family's template, when it has one, so the theoretical structure stays linked next to the suggestion.
            'formula_template_id' => $family->templates()->value('id'),
            'starting_formula_id' => $formula->getKey(),
            'tier' => $data['tier'] ?? null,
        ], array_map(fn (array $line): array => [
            'trade_material_id' => $line['materialId'],
            'percent_ww' => $line['percentWW'],
            'is_qs' => false,
            'phase' => null,
        ], $draft['lines']), $user);

        return [...$created, 'unmapped_roles' => $draft['unmappedRoles'], 'mapped_total' => $draft['mappedTotal']];
    }
}
