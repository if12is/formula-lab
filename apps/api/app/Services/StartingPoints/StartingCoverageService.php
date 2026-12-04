<?php

namespace App\Services\StartingPoints;

use App\Models\ProductFamily;
use App\Models\StartingFormula;
use App\Models\StartingPoint;

/** Per family: which template roles have a sourced range and which have none ("no sourced range yet"). Honest counts, nothing filled in. */
final class StartingCoverageService
{
    public function __construct(private StartingRangeService $ranges) {}

    /**
     * @return list<array{code: string, name: string, group: string, roles: int, sourced: int, unsourced_roles: list<string>, sourced_roles: list<string>, has_formula: bool, ranges: int}>
     */
    public function coverage(): array
    {
        $sourcedByFamily = StartingPoint::query()->get(['product_family_id', 'role'])->groupBy('product_family_id')
            ->map(fn ($rows) => $rows->pluck('role')->unique()->values()->all());
        $rangeCount = StartingPoint::query()->selectRaw('product_family_id, count(*) as total')->groupBy('product_family_id')->pluck('total', 'product_family_id');
        $withFormula = StartingFormula::query()->pluck('product_family_id')->unique()->flip();

        return ProductFamily::query()->with('templates')->orderBy('position')->get()->map(function (ProductFamily $family) use ($sourcedByFamily, $rangeCount, $withFormula): array {
            $roles = $this->ranges->templateRoles($family);
            $covered = $sourcedByFamily->get($family->getKey(), []);
            $sourced = array_values(array_filter($roles, fn (string $role): bool => in_array($role, $covered, true)));

            return [
                'code' => $family->code,
                'name' => $family->displayName(),
                'group' => $family->group,
                'roles' => count($roles),
                'sourced' => count($sourced),
                'sourced_roles' => $sourced,
                'unsourced_roles' => array_values(array_diff($roles, $sourced)),
                'has_formula' => $withFormula->has($family->getKey()),
                'ranges' => (int) ($rangeCount[$family->getKey()] ?? 0),
            ];
        })->all();
    }
}
