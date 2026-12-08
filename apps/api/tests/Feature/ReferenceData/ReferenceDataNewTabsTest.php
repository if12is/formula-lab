<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\ReferenceData\CodexStandard;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Enums\ReferenceData\ReferenceView;
use App\Enums\ReferenceData\ReviewStatus;
use App\Models\CodexOilValue;
use App\Models\DidEntry;
use App\Models\EtlRun;
use App\Models\ReferenceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** E-02 / E-05 / E-11 / V-03: the Codex, DID, import-quality and run-history tabs of the reference-data screen, with their ListFilters. SYNTHETIC rows. */
class ReferenceDataNewTabsTest extends TestCase
{
    use RefreshDatabase;

    private function show(string $view, array $query = []): TestResponse
    {
        return $this->get(route('reference-data.show', ['view' => $view] + $query));
    }

    public function test_every_tab_renders_empty_but_complete_before_any_import(): void
    {
        foreach (['codex', 'did', 'quality', 'runs', 'licences'] as $view) {
            $this->show($view)->assertOk()->assertInertia(fn (Assert $page) => $page->component('ReferenceData/Index')->where('view', $view)->has('list.schema')->has('tabs', count(ReferenceView::cases())));
        }
        $this->show('codex')->assertInertia(fn (Assert $page) => $page->has('list.rows', 0)->where('sources', [])->where('importCommand', 'php artisan etl:codex --file=codex.csv'));
    }

    public function test_the_codex_list_searches_and_filters_and_shows_a_missing_range_as_missing(): void
    {
        CodexOilValue::factory()->create(['oil_name' => 'Synthetic alpha oil', 'oil_key' => 'alpha', 'property' => 'sap', 'min_value' => '100', 'max_value' => '110', 'review_status' => ReviewStatus::Reviewed, 'reviewed_by' => 'R']);
        CodexOilValue::factory()->create(['oil_name' => 'Synthetic beta fat', 'oil_key' => 'beta', 'standard' => CodexStandard::Cxs211, 'property' => 'fa:C12:0', 'min_value' => null, 'max_value' => null]);
        CodexOilValue::factory()->create(['oil_name' => 'Synthetic gone oil', 'removed_at' => '2026-12-01 00:00:00']);

        $this->show('codex')->assertInertia(fn (Assert $page) => $page->has('list.rows', 3)->where('tabs.3.count', 2));
        $this->show('codex', ['search' => 'alpha'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.min', '100')->where('list.rows.0.property_label', __('reference_data.codex.properties.sap')));
        $this->show('codex', ['standard' => 'cxs_211'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.min', null)->where('list.rows.0.max', null));
        $this->show('codex', ['property' => 'sap'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $this->show('codex', ['review' => 'reviewed'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $this->show('codex', ['range' => 'without'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.oil_key', 'beta'));
        $this->show('codex', ['status' => 'removed'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $this->show('codex', ['sort' => 'oil', 'dir' => 'desc'])->assertInertia(fn (Assert $page) => $page->where('list.rows.0.oil_name', 'Synthetic gone oil'));
    }

    public function test_the_did_list_filters_by_review_cas_and_status(): void
    {
        DidEntry::factory()->create(['name' => 'Synthetic alpha ingredient', 'cas_raw' => '50-00-0', 'cas_numbers' => ['50-00-0'], 'parameters' => ['p1' => ['label' => 'P one', 'value' => '1.5', 'raw' => '1.5', 'unit' => 'u', 'page' => 'p. 1']], 'review_status' => ReviewStatus::Reviewed, 'reviewed_by' => 'R']);
        DidEntry::factory()->create(['name' => 'Synthetic beta ingredient']);
        DidEntry::factory()->create(['name' => 'Synthetic gone ingredient', 'removed_at' => '2026-12-01 00:00:00']);

        $this->show('did', ['search' => '50-00-0'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.parameters.0.code', 'p1')->where('list.rows.0.parameters.0.value', '1.5'));
        $this->show('did', ['review' => 'needs_review'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $this->show('did', ['cas' => 'without'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $this->show('did', ['status' => 'removed'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $this->show('did')->assertInertia(fn (Assert $page) => $page->where('tabs.4.count', 2));
    }

    public function test_the_quality_tab_lists_imports_with_their_report_and_filters_by_dataset_attention_and_conflicts(): void
    {
        $clean = ['counts' => ['read' => 2, 'new' => 2, 'changed' => 0, 'removed' => 0, 'unchanged' => 0], 'previous' => null, 'current_rows' => 2, 'nulls' => [], 'conflicts' => ['count' => 0, 'listed' => []], 'needs_attention' => false, 'generated_on' => '2026-12-04'];
        $attention = ['conflicts' => ['count' => 1, 'listed' => [['kind' => 'prohibited_and_listed', 'label' => '50-00-0', 'detail' => 'CosIng Annex II #1']]], 'needs_attention' => true] + $clean;
        ReferenceImport::factory()->create(['dataset' => ReferenceDataset::CodexOils, 'file_name' => 'codex-a.csv', 'quality' => $clean]);
        ReferenceImport::factory()->create(['dataset' => ReferenceDataset::DidList, 'file_name' => 'did-a.csv', 'quality' => $attention, 'gaps' => ['without_cas' => ['SYN-2'], 'needs_review' => 0]]);
        ReferenceImport::factory()->create(['dataset' => ReferenceDataset::DidList, 'file_name' => 'did-old.csv', 'quality' => null]);

        $this->show('quality')->assertInertia(fn (Assert $page) => $page->has('list.rows', 3)->where('tabs', fn ($tabs) => collect($tabs)->firstWhere('value', 'quality')['count'] === 3));
        $this->show('quality', ['dataset' => 'did_list'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $this->show('quality', ['attention' => 'yes'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.file_name', 'did-a.csv')->where('list.rows.0.gaps.0.code', 'without_cas')->where('list.rows.0.quality.conflicts.listed.0.label', '50-00-0'));
        $this->show('quality', ['attention' => 'no'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.file_name', 'codex-a.csv'));
        $this->show('quality', ['conflicts' => 'with'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $this->show('quality', ['conflicts' => 'without'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $this->show('quality', ['search' => 'did-old'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.quality', null));
    }

    public function test_the_runs_tab_lists_runs_filters_them_and_shows_the_schedule(): void
    {
        EtlRun::factory()->create(['job' => EtlJob::Cosing, 'status' => EtlRunStatus::Succeeded, 'summary' => ['datasets' => [['rows_new' => 3, 'rows_changed' => 1, 'rows_removed' => 0]]]]);
        EtlRun::factory()->create(['job' => EtlJob::Prices, 'status' => EtlRunStatus::Failed, 'failure_reason' => 'boom', 'summary' => ['failures' => ['boom']]]);
        EtlRun::factory()->create(['job' => EtlJob::Prices, 'status' => EtlRunStatus::Skipped, 'summary' => ['skipped' => 'locked']]);

        $this->show('runs')->assertInertia(fn (Assert $page) => $page->has('list.rows', 3)->has('schedule', 2)->where('schedule.0.frequency', 'weekly')->where('schedule.1.frequency', 'daily')->where('tabs', fn ($tabs) => collect($tabs)->firstWhere('value', 'runs')['count'] === 3));
        $this->show('runs', ['job' => 'etl:prices'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $this->show('runs', ['status' => 'failed'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.failure_reason', 'boom'));
        $this->show('runs', ['status' => 'succeeded'])->assertInertia(fn (Assert $page) => $page->where('list.rows.0.rows_new', 3)->where('list.rows.0.rows_changed', 1));
        $this->show('runs', ['trigger' => 'manual'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 0));
        $this->show('runs', ['status' => 'skipped'])->assertInertia(fn (Assert $page) => $page->where('list.rows.0.skipped', 'locked'));
    }

    public function test_the_new_screen_texts_exist_in_both_languages_with_the_same_keys(): void
    {
        $ar = app('translator')->get('reference_data', [], 'ar');
        $en = app('translator')->get('reference_data', [], 'en');

        $this->assertSame(array_keys(Arr::dot($en)), array_keys(Arr::dot($ar)));
        foreach (['codex', 'did', 'quality', 'runs', 'licences'] as $view) {
            $this->assertNotEmpty($en[$view]['notice_title']);
            $this->assertNotEmpty($ar[$view]['notice']);
        }
    }
}
