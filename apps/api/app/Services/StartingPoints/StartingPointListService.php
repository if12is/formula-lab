<?php

namespace App\Services\StartingPoints;

use App\Enums\Confidence;
use App\Enums\StartingPoints\StartingBasis;
use App\Http\Filters\ListQuery;
use App\Models\ProductFamily;
use App\Models\Source;
use App\Models\StartingFormula;
use App\Models\StartingPoint;
use App\Support\Families\FamilyData;
use App\Support\StartingPoints\StartingPointPresenter;
use Illuminate\Http\Request;

/** The starting points screen: ranges filtered by family, role, source, confidence and basis (kept in the URL), plus the formulas of the chosen family. */
final class StartingPointListService
{
    public function __construct(
        private StartingPointPresenter $presenter,
        private FamilyData $families,
        private StartingCoverageService $coverage,
    ) {}

    /** @return array<string, mixed> */
    public function page(Request $request): array
    {
        $list = $this->list($request);
        $family = $list['applied']['filters']['family'] ?? null;

        return [
            'list' => $list,
            'formulas' => StartingFormula::query()->with(['source', 'family'])
                ->when(is_string($family) && $family !== '', fn ($query) => $query->where('product_family_id', $family))
                ->orderBy('code')->get()
                ->map(fn (StartingFormula $formula): array => $this->presenter->formula($formula))->all(),
            'coverage' => $this->coverage->coverage(),
            'urls' => [
                'index' => route('starting-points.index', [], false),
                'materials' => route('materials.search', [], false),
                'usageRanges' => route('starting-points.usage-ranges', [], false),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        return ListQuery::for(StartingPoint::query()->with(['source', 'family']), $request)
            ->search(['material_class', 'role', 'quote', 'note'], 'starting_points.search_placeholder')
            ->select(
                'family',
                ProductFamily::query()->orderBy('position')->get()->map(fn (ProductFamily $family): array => ['value' => $family->getKey(), 'label' => $family->displayName()])->all(),
                column: 'product_family_id',
                labelKey: 'starting_points.filters.family',
            )
            ->select(
                'role',
                array_map(fn (string $role): array => ['value' => $role, 'label' => __("families.roles.{$role}")], $this->families->registry()['vocabulary']['roles']),
                labelKey: 'starting_points.filters.role',
            )
            ->select(
                'source',
                Source::query()->whereIn('id', StartingPoint::query()->select('source_id'))->orderBy('title')->get()->map(fn (Source $source): array => ['value' => $source->getKey(), 'label' => $source->title])->all(),
                column: 'source_id',
                labelKey: 'starting_points.filters.source',
            )
            ->select(
                'confidence',
                array_map(fn (Confidence $case): array => ['value' => $case->value, 'label' => __("enums.confidence.{$case->value}")], array_values(array_filter(Confidence::cases(), fn (Confidence $case): bool => $case !== Confidence::L7Estimate))),
                labelKey: 'starting_points.filters.confidence',
            )
            ->select('basis', array_map(fn (StartingBasis $case): array => ['value' => $case->value, 'label' => $case->label()], StartingBasis::cases()), labelKey: 'starting_points.filters.basis')
            ->sortable(['role', 'material' => 'material_class', 'max' => 'max_pct', 'confidence', 'basis'], default: 'role', labelPrefix: 'starting_points.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (StartingPoint $range): array => $this->presenter->range($range));
    }
}
