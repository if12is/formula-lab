<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\ReferenceView;
use App\Models\CosingEntry;
use App\Models\IfraProductType;
use App\Models\IfraStandard;
use Illuminate\Http\Request;

/** The reference-data screen: the tab asked for, its list (filters kept in the URL), where its rows came from and the licence note. */
final class ReferenceDataPageService
{
    public function __construct(
        private CosingListService $cosing,
        private IfraStandardListService $standards,
        private IfraProductTypeListService $productTypes,
        private ReferenceSourceService $sources,
    ) {}

    /** @return array<string, mixed> */
    public function page(Request $request, ReferenceView $view): array
    {
        return [
            'view' => $view->value,
            'tabs' => array_map(fn (ReferenceView $tab): array => [
                'value' => $tab->value,
                'label' => $tab->label(),
                'href' => route('reference-data.show', ['view' => $tab->value], false),
                'count' => $this->count($tab),
            ], ReferenceView::cases()),
            'list' => match ($view) {
                ReferenceView::Cosing => $this->cosing->list($request),
                ReferenceView::Ifra => $this->standards->list($request),
                ReferenceView::Categories => $this->productTypes->list($request),
            },
            'categories' => $view === ReferenceView::Categories ? $this->productTypes->categories() : [],
            'tableCategories' => IfraStandardListService::TABLE_CATEGORIES,
            'sources' => $this->sources->sources($view),
            'licence' => $this->sources->licence($view),
            'importCommand' => match ($view) {
                ReferenceView::Cosing => 'php artisan etl:cosing',
                ReferenceView::Ifra => 'php artisan etl:ifra --only=standards',
                ReferenceView::Categories => 'php artisan etl:ifra --only=categories',
            },
        ];
    }

    private function count(ReferenceView $view): int
    {
        return match ($view) {
            ReferenceView::Cosing => CosingEntry::query()->whereNull('removed_at')->count(),
            ReferenceView::Ifra => IfraStandard::query()->whereNull('removed_at')->count(),
            ReferenceView::Categories => IfraProductType::query()->whereNull('removed_at')->count(),
        };
    }
}
