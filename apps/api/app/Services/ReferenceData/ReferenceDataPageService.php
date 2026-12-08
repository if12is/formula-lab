<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\ReferenceView;
use App\Models\CodexOilValue;
use App\Models\CosingEntry;
use App\Models\DidEntry;
use App\Models\EtlRun;
use App\Models\FrameFormulationLimit;
use App\Models\IfraProductType;
use App\Models\IfraStandard;
use App\Models\ObfProduct;
use App\Models\PubchemCompound;
use App\Models\ReferenceImport;
use App\Models\ReferenceWatchCheck;
use App\Models\SoapOilRecord;
use Illuminate\Http\Request;

/** The reference-data screen: the tab asked for, its list (filters kept in the URL), where its rows came from, the licence note, the import quality reports, the run history and the licence register. */
final class ReferenceDataPageService
{
    public function __construct(
        private CosingListService $cosing,
        private IfraStandardListService $standards,
        private IfraProductTypeListService $productTypes,
        private CodexListService $codex,
        private DidListService $did,
        private FrameFormulationListService $frame,
        private FrameFormulationCoverageService $frameCoverage,
        private FrameConstraintService $frameConstraints,
        private ObfListService $obf,
        private PubchemListService $pubchem,
        private SoapOilListService $soap,
        private SoapCodexComparisonService $soapCodex,
        private ImportQualityListService $quality,
        private EtlRunListService $runs,
        private ReferenceWatchListService $watchList,
        private ReferenceWatchService $watch,
        private LicenceRegisterService $licences,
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
                ReferenceView::Codex => $this->codex->list($request),
                ReferenceView::Did => $this->did->list($request),
                ReferenceView::Frame => $this->frame->list($request),
                ReferenceView::Obf => $this->obf->list($request),
                ReferenceView::Pubchem => $this->pubchem->list($request),
                ReferenceView::Soap => $this->soap->list($request),
                ReferenceView::Quality => $this->quality->list($request),
                ReferenceView::Runs => $this->runs->list($request),
                ReferenceView::Watch => $this->watchList->list($request),
                ReferenceView::Licences => $this->licences->list($request),
            },
            'categories' => $view === ReferenceView::Categories ? $this->productTypes->categories() : [],
            'tableCategories' => IfraStandardListService::TABLE_CATEGORIES,
            'coverage' => $view === ReferenceView::Frame ? $this->frameCoverage->coverage() : null,
            'constraints' => $view === ReferenceView::Frame ? $this->frameConstraints->constraints() : null,
            'comparison' => $view === ReferenceView::Soap ? $this->soapCodex->summary() : null,
            'sources' => $this->sources->sources($view),
            'licence' => $this->sources->licence($view),
            'schedule' => $view === ReferenceView::Runs ? $this->runs->schedule() : [],
            'watch' => $view === ReferenceView::Watch ? ['sources' => $this->watch->statuses(), 'schedule' => $this->watch->schedule(), 'open_changes' => $this->watch->openChanges()] : null,
            'importCommand' => match ($view) {
                ReferenceView::Cosing => 'php artisan etl:cosing',
                ReferenceView::Ifra => 'php artisan etl:ifra --only=standards',
                ReferenceView::Categories => 'php artisan etl:ifra --only=categories',
                ReferenceView::Codex => 'php artisan etl:codex --file=codex.csv',
                ReferenceView::Did => 'php artisan etl:did --file=did.csv',
                ReferenceView::Frame => 'php artisan etl:frame-formulations',
                ReferenceView::Obf => 'php artisan etl:obf',
                ReferenceView::Pubchem => 'php artisan etl:pubchem',
                ReferenceView::Soap => 'php artisan etl:soap-oils',
                ReferenceView::Quality => 'php artisan etl:cosing',
                ReferenceView::Runs => 'php artisan etl:cosing',
                ReferenceView::Watch => 'php artisan reference:watch',
                ReferenceView::Licences => 'php artisan reference:licences',
            },
        ];
    }

    private function count(ReferenceView $view): int
    {
        return match ($view) {
            ReferenceView::Cosing => CosingEntry::query()->whereNull('removed_at')->count(),
            ReferenceView::Ifra => IfraStandard::query()->whereNull('removed_at')->count(),
            ReferenceView::Categories => IfraProductType::query()->whereNull('removed_at')->count(),
            ReferenceView::Codex => CodexOilValue::query()->whereNull('removed_at')->count(),
            ReferenceView::Did => DidEntry::query()->whereNull('removed_at')->count(),
            ReferenceView::Frame => FrameFormulationLimit::query()->whereNull('removed_at')->count(),
            ReferenceView::Obf => ObfProduct::query()->whereNull('removed_at')->count(),
            ReferenceView::Pubchem => PubchemCompound::query()->whereNull('removed_at')->count(),
            ReferenceView::Soap => SoapOilRecord::query()->whereNull('removed_at')->count(),
            ReferenceView::Quality => ReferenceImport::query()->count(),
            ReferenceView::Runs => EtlRun::query()->count(),
            ReferenceView::Watch => ReferenceWatchCheck::query()->count(),
            ReferenceView::Licences => count($this->licences->entries()),
        };
    }
}
