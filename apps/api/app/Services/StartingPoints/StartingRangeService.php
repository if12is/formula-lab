<?php

namespace App\Services\StartingPoints;

use App\Models\Formula;
use App\Models\ProductFamily;
use App\Models\StartingFormula;
use App\Models\StartingPoint;
use App\Support\StartingPoints\StartingPointPresenter;

/**
 * The sourced ranges and formulas of one family, grouped by role: the single read behind the formula editor's hints, the family
 * view and the assistant's get_starting_point. A template role with no row is listed in `no_sourced_range` so a screen says so
 * instead of showing nothing, and nothing is ever filled in.
 */
final class StartingRangeService
{
    public function __construct(private StartingPointPresenter $presenter) {}

    /**
     * @return array{family: array{id: string, code: string, name: string}, roles: list<array{role: string, rows: list<array<string, mixed>>}>, no_sourced_range: list<string>, formulas: list<array<string, mixed>>}
     */
    public function forFamily(ProductFamily $family, ?string $role = null): array
    {
        $rows = StartingPoint::query()
            ->with(['source', 'family'])
            ->where('product_family_id', $family->getKey())
            ->when($role !== null, fn ($query) => $query->where('role', $role))
            ->orderBy('role')->orderBy('material_class')->orderBy('context')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row->role][] = $this->presenter->range($row);
        }

        $templateRoles = $this->templateRoles($family);

        return [
            'family' => ['id' => $family->getKey(), 'code' => $family->code, 'name' => $family->displayName()],
            'roles' => array_map(fn (string $name, array $items): array => ['role' => $name, 'rows' => $items], array_keys($grouped), array_values($grouped)),
            'no_sourced_range' => array_values(array_filter($templateRoles, fn (string $name): bool => ! isset($grouped[$name]) && ($role === null || $role === $name))),
            'formulas' => StartingFormula::query()->with(['source', 'family'])->where('product_family_id', $family->getKey())->orderBy('code')->get()
                ->map(fn (StartingFormula $formula): array => $this->presenter->formula($formula))->all(),
        ];
    }

    /** What the formula editor shows: the ranges of the formula's family, and where the formula came from when it started from a suggestion. */
    public function forFormula(Formula $formula): ?array
    {
        if ($formula->product_family_id === null) {
            return null;
        }

        $family = ProductFamily::query()->find($formula->product_family_id);
        if ($family === null) {
            return null;
        }

        $origin = $formula->starting_formula_id === null ? null : StartingFormula::query()->with(['source', 'family'])->find($formula->starting_formula_id);

        return [
            ...$this->forFamily($family),
            'origin' => $origin === null ? null : $this->presenter->formula($origin),
        ];
    }

    /** @return list<string> The distinct roles of the family's templates, in template order. */
    public function templateRoles(ProductFamily $family): array
    {
        $roles = [];
        foreach ($family->templates as $template) {
            foreach ($template->lines as $line) {
                $roles[$line['role']] = true;
            }
        }

        return array_keys($roles);
    }
}
