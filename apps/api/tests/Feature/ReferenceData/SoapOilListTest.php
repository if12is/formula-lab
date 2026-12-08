<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\ReviewStatus;
use App\Enums\ReferenceData\SoapCodexVerdict;
use App\Enums\ReferenceData\SoapOilCategory;
use App\Models\CodexOilValue;
use App\Models\SoapOilRecord;
use App\Services\ReferenceData\SoapCodexComparisonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** E-08: the soapformulator.com tab: the list with its filters kept in the URL, the Codex verdict of each record and the conflict report. SYNTHETIC rows. */
class SoapOilListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
    }

    private function show(array $query = []): TestResponse
    {
        return $this->get(route('reference-data.show', ['view' => 'soap'] + $query));
    }

    private function oil(string $key, array $attributes = []): SoapOilRecord
    {
        return SoapOilRecord::factory()->create(['oil_key' => $key, 'name' => 'Synthetic '.$key] + $attributes);
    }

    private function codex(string $oil, string $property, ?string $min, ?string $max, array $extra = []): CodexOilValue
    {
        return CodexOilValue::factory()->create(['oil_key' => $oil, 'property' => $property, 'min_value' => $min, 'max_value' => $max, 'unit' => 'synthetic unit', 'source_page' => 'p. 9', 'review_status' => ReviewStatus::Reviewed] + $extra);
    }

    /** Four records standing four ways against Codex, plus one removed record. */
    private function seedFour(): void
    {
        $this->oil('alpha', ['sap_min' => '100', 'sap_max' => '110', 'primary_is_codex' => true]);                         // identical to Codex: consistent
        $this->oil('beta', ['sap_typical' => '150', 'disputed_note' => 'SYNTHETIC caution']);                            // 150 vs 140..149: conflict
        $this->oil('gamma', ['category' => SoapOilCategory::Butter, 'iodine_min' => '30', 'iodine_max' => '40', 'not_for_soap_note' => 'SYNTHETIC reason']); // 30..40 vs 35..60: partial
        $this->oil('delta', ['category' => SoapOilCategory::Wax]);                                                          // states nothing: no Codex to compare
        $this->oil('gone', ['sap_typical' => '1', 'removed_at' => '2026-12-01 00:00:00']);
        $this->codex('alpha', 'sap', '100', '110');
        $this->codex('beta', 'sap', '140', '149');
        $this->codex('gamma', 'iodine', '35', '60');
        $this->codex('gone', 'sap', '5', '6');
    }

    public function test_the_tab_renders_empty_but_complete_before_any_import_and_says_nothing_could_be_compared(): void
    {
        $this->show()->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ReferenceData/Index')->where('view', 'soap')->has('list.rows', 0)->has('list.schema')->where('sources', [])
            ->where('importCommand', 'php artisan etl:soap-oils')
            ->where('licence.licence', 'ODbL 1.0')
            ->where('comparison.records', 0)->where('comparison.codex_rows', 0)->where('comparison.disagreements_total', 0));
    }

    public function test_every_record_carries_its_verdict_and_the_properties_that_disagree(): void
    {
        $this->seedFour();

        $rows = collect($this->show()->viewData('page')['props']['list']['rows'])->keyBy('key');
        $this->assertSame(['consistent', 'conflict', 'partial', 'no_codex'], [$rows['alpha']['verdict'], $rows['beta']['verdict'], $rows['gamma']['verdict'], $rows['delta']['verdict']]);
        $this->assertSame('Conflict with Codex', $rows['beta']['verdict_label']);
        $this->assertNull($rows['gone']['verdict'], 'a removed record is not compared');
        $this->assertTrue($rows['gone']['removed']);

        $beta = $rows['beta']['comparison'][0];
        $this->assertSame(['sap', 'Saponification value (SAP)', 'conflict'], [$beta['property'], $beta['property_label'], $beta['verdict']]);
        $this->assertSame(['min' => null, 'max' => null, 'typical' => '150'], $beta['soap']);
        $this->assertSame(['140', '149', 'cxs_210', 'p. 9'], [$beta['codex']['min'], $beta['codex']['max'], $beta['codex']['standard'], $beta['codex']['page']]);
        $this->assertSame([], $rows['delta']['comparison'], 'a record that states no comparable value has nothing to show');
    }

    public function test_the_report_counts_each_verdict_and_lists_the_disagreements_conflict_first(): void
    {
        $this->seedFour();

        $this->show()->assertInertia(fn (Assert $page) => $page
            ->where('comparison.records', 4, 'the removed record is not counted')
            ->where('comparison.codex_rows', 4)
            ->where('comparison.compared_records', 3)
            ->where('comparison.compared_values', 3)
            ->where('comparison.by_verdict', ['conflict' => 1, 'partial' => 1, 'consistent' => 1, 'no_codex' => 1])
            ->where('comparison.disagreements_total', 2)
            ->where('comparison.disagreements.0.key', 'beta')
            ->where('comparison.disagreements.0.verdict', 'conflict')
            ->where('comparison.disagreements.0.property_label', 'Saponification value (SAP)')
            ->where('comparison.disagreements.1.key', 'gamma')
            ->where('comparison.disagreements.1.verdict', 'partial')
            ->where('comparison.disagreements.1.codex.min', '35')
            ->where('comparison.disagreements.1.codex.max', '60'));
    }

    public function test_the_filters_narrow_the_list_and_the_state_is_in_the_url(): void
    {
        $this->seedFour();
        $keys = fn (array $query): array => collect($this->show($query)->viewData('page')['props']['list']['rows'])->pluck('key')->sort()->values()->all();

        $this->assertSame(['alpha', 'beta', 'delta', 'gamma', 'gone'], $keys([]));
        $this->assertSame(['beta'], $keys(['search' => 'beta']));
        $this->assertSame(['gamma'], $keys(['category' => 'butter']));
        $this->assertSame(['beta'], $keys(['codex' => 'conflict']));
        $this->assertSame(['gamma'], $keys(['codex' => 'partial']));
        $this->assertSame(['alpha'], $keys(['codex' => 'consistent']));
        $this->assertSame(['delta'], $keys(['codex' => 'no_codex']));
        $this->assertSame(['alpha'], $keys(['primary' => 'codex']));
        $this->assertSame(['beta', 'delta', 'gamma', 'gone'], $keys(['primary' => 'other']));
        $this->assertSame(['beta'], $keys(['caution' => 'disputed']));
        $this->assertSame(['gamma'], $keys(['caution' => 'not_for_soap']));
        $this->assertSame(['alpha', 'delta', 'gone'], $keys(['caution' => 'none']));
        $this->assertSame(['alpha', 'beta', 'gone'], $keys(['sap' => 'with']));
        $this->assertSame(['delta', 'gamma'], $keys(['sap' => 'without']));
        $this->assertSame(['gone'], $keys(['status' => 'removed']));
        $this->assertSame(['alpha', 'beta', 'delta', 'gamma'], $keys(['status' => 'current']));
        $this->assertSame(['alpha'], $keys(['codex' => 'consistent', 'primary' => 'codex', 'status' => 'current']), 'filters combine');
        $this->assertSame([], $keys(['codex' => 'conflict', 'primary' => 'codex']));
    }

    public function test_the_list_sorts_and_pages_and_ignores_an_unknown_filter_value(): void
    {
        $this->seedFour();
        $names = fn (array $query): array => collect($this->show($query)->viewData('page')['props']['list']['rows'])->pluck('key')->all();

        $this->assertSame(['gone', 'gamma', 'delta', 'beta', 'alpha'], $names(['sort' => 'name', 'dir' => 'desc']));
        $this->assertSame(['alpha', 'beta'], $names(['per' => 10, 'sort' => 'sap', 'dir' => 'asc', 'status' => 'current', 'category' => 'oil']));
        $this->assertSame(5, count($names(['codex' => 'nonsense'])), 'a value outside the whitelist is ignored');
        $this->show(['per' => 10, 'page' => 2])->assertInertia(fn (Assert $page) => $page->has('list.rows', 0)->where('list.meta.total', 5));
    }

    public function test_a_property_without_a_codex_row_is_not_compared_and_never_counts_as_agreeing(): void
    {
        $record = $this->oil('solo', ['sap_min' => '100', 'sap_max' => '110', 'iodine_typical' => '50']);
        $this->codex('solo', 'sap', '100', '110');

        $comparison = app(SoapCodexComparisonService::class)->compareRecord($record, CodexOilValue::query()->where('oil_key', 'solo')->get());

        $this->assertSame(SoapCodexVerdict::Consistent, $comparison['verdict']);
        $this->assertSame(['sap' => SoapCodexVerdict::Consistent, 'iodine' => SoapCodexVerdict::NoCodex], collect($comparison['items'])->pluck('verdict', 'property')->all());
    }
}
