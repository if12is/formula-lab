<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\IfraLimitKind;
use App\Http\Filters\ListQuery;
use App\Models\IfraCategory;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Support\ReferenceData\IfraOverviewParser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The IFRA standards browser: one row per standard with its limit for the chosen product category (all categories in the row's drawer). */
final class IfraStandardListService
{
    /** The category columns shown in the table; the drawer lists all of them. */
    public const TABLE_CATEGORIES = ['4', '5A', '9', '10A', '10B'];

    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        $category = (string) $request->query('category', '');
        $category = in_array($category, IfraOverviewParser::CATEGORY_CODES, true) ? $category : null;
        $order = array_flip(IfraOverviewParser::CATEGORY_CODES);

        return ListQuery::for(IfraStandard::query()->with('limits'), $request)
            ->search(['name', 'cas_text', 'synonyms', 'standard_key'], 'reference_data.ifra.search_placeholder')
            ->select('category', array_map(fn (string $code): array => ['value' => $code, 'label' => str_replace('{code}', $code, __('reference_data.ifra.category'))], IfraOverviewParser::CATEGORY_CODES), labelKey: 'reference_data.ifra.filters.category', using: fn (Builder $query, string $value): Builder => $query->whereHas('limits', fn (Builder $limits) => $limits->where('category_code', $value)->where('kind', '!=', IfraLimitKind::NotStated->value)))
            ->select('kind', IfraLimitKind::class, labelKey: 'reference_data.ifra.filters.kind', using: fn (Builder $query, string $value): Builder => $query->whereHas('limits', function (Builder $limits) use ($value, $category): void {
                $limits->where('kind', $value);

                if ($category !== null) {
                    $limits->where('category_code', $category);
                }
            }))
            ->select('type', [
                ['value' => 'prohibition', 'labelKey' => 'reference_data.ifra.types.prohibition'],
                ['value' => 'restriction', 'labelKey' => 'reference_data.ifra.types.restriction'],
                ['value' => 'specification', 'labelKey' => 'reference_data.ifra.types.specification'],
            ], labelKey: 'reference_data.ifra.filters.type', using: fn (Builder $query, string $value): Builder => $query->whereJsonContains('types', $value))
            ->select('amendment', IfraStandard::query()->whereNotNull('amendment')->distinct()->orderBy('amendment')->pluck('amendment')->map(fn (int $amendment): array => ['value' => (string) $amendment, 'label' => __('reference_data.ifra.amendment_value', ['number' => $amendment])])->all(), labelKey: 'reference_data.ifra.filters.amendment')
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'reference_data.status.current'],
                ['value' => 'removed', 'labelKey' => 'reference_data.status.removed'],
            ], labelKey: 'reference_data.ifra.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['key' => 'standard_key', 'name', 'amendment'], default: 'key', labelPrefix: 'reference_data.ifra.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(function (IfraStandard $standard) use ($order, $category): array {
                $limits = $standard->limits->sortBy(fn (IfraStandardLimit $limit): int => $order[$limit->category_code] ?? 99)->values();

                return [
                    'id' => $standard->getKey(),
                    'key' => $standard->standard_key,
                    'name' => $standard->name,
                    'cas' => $standard->cas_numbers,
                    'cas_comment' => $standard->cas_comment,
                    'synonyms' => $standard->synonyms,
                    'types' => $standard->types,
                    'amendment' => $standard->amendment,
                    'last_publication_year' => $standard->last_publication_year,
                    'previous_publication_years' => $standard->previous_publication_years,
                    'implementation_new' => $standard->implementation_new,
                    'implementation_existing' => $standard->implementation_existing,
                    'intrinsic_property' => $standard->intrinsic_property,
                    'notes' => array_values(array_filter([$standard->prohibition_notes, $standard->restriction_notes, $standard->specification_notes, $standard->phototoxicity_note])),
                    'standard_url' => $standard->standard_url,
                    'removed' => $standard->removed_at !== null,
                    'version' => $standard->document_version,
                    'retrieved_on' => $standard->retrieved_at->toDateString(),
                    'confidence' => $standard->confidence,
                    'selected_category' => $category,
                    'limits' => $limits->map(fn (IfraStandardLimit $limit): array => $this->limit($limit))->all(),
                ];
            });
    }

    /** @return array{category: string, kind: string, limit: string|null, raw_text: string|null} */
    private function limit(IfraStandardLimit $limit): array
    {
        return ['category' => $limit->category_code, 'kind' => $limit->kind->value, 'limit' => $limit->limit_percent, 'raw_text' => $limit->raw_text];
    }

    /** @return list<array{code: string, label: string}> */
    public function categoryOptions(): array
    {
        return IfraCategory::query()->whereNull('removed_at')->orderBy('position')->get()->map(fn (IfraCategory $category): array => ['code' => $category->code, 'label' => $category->description ?? $category->code])->all();
    }
}
