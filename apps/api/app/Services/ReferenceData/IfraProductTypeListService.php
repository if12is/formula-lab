<?php

namespace App\Services\ReferenceData;

use App\Http\Filters\ListQuery;
use App\Models\IfraCategory;
use App\Models\IfraProductType;
use App\Models\IfraStandardLimit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The IFRA categories screen: every category with the guidance's wording, and the product types the guidance places in each. */
final class IfraProductTypeListService
{
    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        $wording = IfraCategory::query()->pluck('description', 'code');
        $groups = IfraCategory::query()->whereNull('removed_at')->orderBy('position')->pluck('group_code')->unique()->values();

        return ListQuery::for(IfraProductType::query(), $request)
            ->search(['product_type'], 'reference_data.categories.search_placeholder')
            ->select('category', IfraCategory::query()->whereNull('removed_at')->orderBy('position')->pluck('code')->map(fn (string $code): array => ['value' => $code, 'label' => str_replace('{code}', $code, __('reference_data.ifra.category'))])->all(), column: 'category_code', labelKey: 'reference_data.categories.filters.category')
            ->select('group', $groups->map(fn (string $group): array => ['value' => $group, 'label' => str_replace('{group}', $group, __('reference_data.categories.group'))])->all(), labelKey: 'reference_data.categories.filters.group', using: fn (Builder $query, string $value): Builder => $query->whereIn('category_code', IfraCategory::query()->where('group_code', $value)->select('code')))
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.categories.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['product' => 'product_type', 'category' => 'category_code'], default: 'category', labelPrefix: 'reference_data.categories.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (IfraProductType $type): array => [
                'id' => $type->getKey(),
                'product_type' => $type->product_type,
                'category' => $type->category_code,
                'wording' => $wording->get($type->category_code),
                'removed' => $type->removed_at !== null,
                'version' => $type->document_version,
                'retrieved_on' => $type->retrieved_at->toDateString(),
                'confidence' => $type->confidence,
            ]);
    }

    /**
     * The categories with how many product types and how many standards with a stated limit each has.
     *
     * @return list<array{code: string, group: string, description: string|null, product_types: int, limits: int}>
     */
    public function categories(): array
    {
        $types = IfraProductType::query()->whereNull('removed_at')->selectRaw('category_code, count(*) as total')->groupBy('category_code')->pluck('total', 'category_code');
        $limits = IfraStandardLimit::query()->where('kind', 'limit')->selectRaw('category_code, count(*) as total')->groupBy('category_code')->pluck('total', 'category_code');

        return IfraCategory::query()->whereNull('removed_at')->orderBy('position')->get()->map(fn (IfraCategory $category): array => [
            'code' => $category->code,
            'group' => $category->group_code,
            'description' => $category->description,
            'product_types' => (int) ($types->get($category->code) ?? 0),
            'limits' => (int) ($limits->get($category->code) ?? 0),
        ])->all();
    }
}
