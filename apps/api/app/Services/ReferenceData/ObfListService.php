<?php

namespace App\Services\ReferenceData;

use App\Http\Filters\ListQuery;
use App\Models\ObfProduct;
use App\Models\ObfProductIngredient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * E-09: the Open Beauty Facts products sold in Egypt with their ingredient order. A market-analysis browser: filters by brand, category, one ingredient and
 * the position it must hold on the pack. Never a compliance source, so nothing here is compared with the regulatory data.
 */
final class ObfListService
{
    /** How many ingredients of a product the table shows before "+N"; the drawer-less row keeps the whole text in its tooltip. */
    private const SHOWN_INGREDIENTS = 8;

    /** The positions the "position" filter offers: the ingredient must be among the first N on the pack. */
    private const POSITIONS = [1, 3, 5, 10];

    /** The most ingredients / brands / categories offered in a filter list (the search box reaches the rest). */
    private const OPTIONS_LIMIT = 500;

    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        return ListQuery::for(ObfProduct::query()->with('ingredients'), $request)
            ->search(['name', 'brands_raw', 'code', 'ingredients.name'], 'reference_data.obf.search_placeholder')
            ->select('brand', $this->brandOptions(), labelKey: 'reference_data.obf.filters.brand')
            ->select('category', $this->categoryOptions(), labelKey: 'reference_data.obf.filters.category')
            ->select('ingredient', optionsUrl: route('reference-data.obf.ingredients', [], false), labelKey: 'reference_data.obf.filters.ingredient', using: fn (Builder $query, string $name): Builder => $this->withIngredient($query, $name, (int) $request->query('position', 0)))
            ->select('position', array_map(fn (int $position): array => ['value' => (string) $position, 'labelKey' => "reference_data.obf.position.{$position}"], self::POSITIONS), labelKey: 'reference_data.obf.filters.position', using: fn (Builder $query): Builder => $query)
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.obf.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['name' => 'name', 'brand' => 'brand', 'ingredients' => 'ingredient_count', 'modified' => 'source_modified_on', 'retrieved' => 'retrieved_at'], default: 'name', labelPrefix: 'reference_data.obf.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (ObfProduct $row): array => [
                'id' => $row->getKey(),
                'code' => $row->code,
                'name' => $row->name,
                'brand' => $row->brand,
                'category' => $row->category,
                'category_label' => $this->categoryLabel($row->category),
                'ingredients' => $row->ingredients->take(self::SHOWN_INGREDIENTS)->map(fn (ObfProductIngredient $item): array => ['position' => $item->position, 'name' => $item->name])->values()->all(),
                'ingredient_count' => $row->ingredient_count,
                'ingredients_text' => $row->ingredients_text,
                'source_url' => $row->source_url,
                'source_modified_on' => $row->source_modified_on?->toDateString(),
                'retrieved_on' => $row->retrieved_at->toDateString(),
                'confidence' => $row->confidence,
                'removed' => $row->removed_at !== null,
            ]);
    }

    /** @return list<array{value: string, label: string}> The ingredients named most often, for the ingredient filter. */
    public function ingredientOptions(): array
    {
        return ObfProductIngredient::query()
            ->join('obf_products', 'obf_products.id', '=', 'obf_product_ingredients.obf_product_id')
            ->whereNull('obf_products.removed_at')
            ->selectRaw('min(obf_product_ingredients.name) as name, lower(obf_product_ingredients.name) as lowered, count(*) as uses')
            ->groupByRaw('lower(obf_product_ingredients.name)')
            ->orderByDesc('uses')
            ->orderBy('lowered')
            ->limit(self::OPTIONS_LIMIT)
            ->get()
            ->map(fn ($row): array => ['value' => (string) $row->name, 'label' => $row->name.' ('.$row->uses.')'])
            ->all();
    }

    /** Products that list the ingredient (any case), and, when a position is given, within the first N on the pack. */
    private function withIngredient(Builder $query, string $name, int $position): Builder
    {
        return $query->whereHas('ingredients', function (Builder $inner) use ($name, $position): void {
            $inner->whereRaw('lower(obf_product_ingredients.name) = ?', [mb_strtolower($name)]);

            if (in_array($position, self::POSITIONS, true)) {
                $inner->where('obf_product_ingredients.position', '<=', $position);
            }
        });
    }

    /** @return list<array{value: string, label: string}> */
    private function brandOptions(): array
    {
        return ObfProduct::query()->whereNotNull('brand')->distinct()->orderBy('brand')->limit(self::OPTIONS_LIMIT)->pluck('brand')->map(fn (string $brand): array => ['value' => $brand, 'label' => $brand])->all();
    }

    /** @return list<array{value: string, label: string}> */
    private function categoryOptions(): array
    {
        return ObfProduct::query()->whereNotNull('category')->distinct()->orderBy('category')->limit(self::OPTIONS_LIMIT)->pluck('category')->map(fn (string $category): array => ['value' => $category, 'label' => (string) $this->categoryLabel($category)])->all();
    }

    /** "en:body-lotions" is shown as "body lotions". */
    private function categoryLabel(?string $tag): ?string
    {
        return $tag === null ? null : Str::of($tag)->after(':')->replace('-', ' ')->toString();
    }
}
