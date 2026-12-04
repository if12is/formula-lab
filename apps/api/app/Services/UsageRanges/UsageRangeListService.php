<?php

namespace App\Services\UsageRanges;

use App\Enums\UsageRanges\UsageRangeLevel;
use App\Http\Filters\ListQuery;
use App\Models\UsageRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The reported-usage-ranges screen: substance x product category rows with their record counts and min / median / max, filtered by category, level, size and status (kept in the URL). */
final class UsageRangeListService
{
    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        $current = UsageRange::query()->whereNull('removed_at');

        return ListQuery::for(UsageRange::query(), $request)
            ->search(['substance_name', 'cas', 'dtxsid', 'puc_general_category', 'puc_product_family', 'puc_product_type'], 'usage_ranges.search_placeholder')
            ->select('general', $this->values(clone $current, 'puc_general_category'), column: 'puc_general_category', labelKey: 'usage_ranges.filters.general')
            ->select('family', $this->values(clone $current, 'puc_product_family'), column: 'puc_product_family', labelKey: 'usage_ranges.filters.family')
            ->select('level', UsageRangeLevel::class, labelKey: 'usage_ranges.filters.level')
            ->numberRange('records', 'n_records', 'usage_ranges.filters.records')
            ->numberRange('median', 'median_percent', 'usage_ranges.filters.median')
            ->select('status', [
                ['value' => 'current', 'labelKey' => 'usage_ranges.status.current'],
                ['value' => 'removed', 'labelKey' => 'usage_ranges.status.removed'],
            ], labelKey: 'usage_ranges.filters.status', using: fn (Builder $query, string $value): Builder => $value === 'removed' ? $query->whereNotNull('removed_at') : $query->whereNull('removed_at'))
            ->sortable(['substance' => 'substance_name', 'category' => 'puc_product_family', 'records' => 'n_records', 'median' => 'median_percent', 'max' => 'max_percent'], default: 'substance', labelPrefix: 'usage_ranges.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (UsageRange $range): array => [
                'id' => $range->getKey(),
                'substance' => $range->substance_name,
                'cas' => $range->cas,
                'dtxsid' => $range->dtxsid,
                'general' => $range->puc_general_category,
                'family' => $range->puc_product_family,
                'type' => $range->puc_product_type === '' ? null : $range->puc_product_type,
                'level' => $range->level->value,
                'records' => $range->n_records,
                'documents' => $range->n_documents,
                'sources' => $range->n_sources,
                'min' => $this->percent($range->min_percent),
                'median' => $this->percent($range->median_percent),
                'max' => $this->percent($range->max_percent),
                'basis' => $range->basis,
                'removed' => $range->removed_at !== null,
                'retrieved_on' => $range->retrieved_at->toDateString(),
                'confidence' => $range->confidence,
            ]);
    }

    /**
     * @param  Builder<UsageRange>  $query
     * @return list<array{value: string, label: string}>
     */
    private function values(Builder $query, string $column): array
    {
        return $query->where($column, '!=', '')->distinct()->orderBy($column)->pluck($column)->map(fn (string $value): array => ['value' => $value, 'label' => $value])->all();
    }

    /** Exact decimal text as PostgreSQL returns it ("5.000000000000000") without trailing zeros. */
    private function percent(mixed $value): string
    {
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
