<?php

namespace Tests\Feature\Compliance;

use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\IfraLimitKind;
use App\Exceptions\Domain\ReferenceSettingsException;
use App\Models\CosingEntry;
use App\Models\IfraCategory;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Services\Compliance\ReferenceCoverageService;
use App\Support\Compliance\ReferenceSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * N-03 / M-05 / N-10: the imported CosIng and IFRA rows as the compliance engine reads them. FICTIONAL substances and limits (CAS "TEST-R00x"):
 * the rows stand for nothing real. The engine does the judging (and has its own Vitest cases); here the server hands it the right rows,
 * refuses a bad request, reads its settings strictly, and summarises what the engine can enforce.
 */
class ReferenceRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['compliance_reference.cosing_percent_basis' => null]);
    }

    public function test_the_cosing_percent_basis_ships_as_an_unverified_owner_decision(): void
    {
        // The shipped default (no env override) is the owner decision of 2026-12-07 (OWNER-DECISIONS.md item 5): no official source states the basis (docs/cosing-percent-basis.md).
        $shipped = require config_path('compliance_reference.php');

        $this->assertSame('w/w', $shipped['cosing_percent_basis']);
        $this->assertSame('owner_decision', $shipped['cosing_percent_basis_origin']);
        $this->assertSame('2026-12-07', $shipped['cosing_percent_basis_decided_at']);
        $this->assertSame('owner', $shipped['cosing_percent_basis_decided_by']);
        $this->assertFalse($shipped['cosing_percent_basis_verified']);
        $this->assertStringContainsString('OWNER-DECISIONS.md', $shipped['cosing_percent_basis_reference']);
        $this->assertFileExists(base_path('../../docs/cosing-percent-basis.md'));
    }

    public function test_the_shipped_basis_reaches_the_engine_with_its_provenance_and_can_be_switched_off(): void
    {
        config([
            'compliance_reference.cosing_percent_basis' => 'w/w',
            'compliance_reference.cosing_percent_basis_origin' => 'owner_decision',
            'compliance_reference.cosing_percent_basis_decided_at' => '2026-12-07',
            'compliance_reference.cosing_percent_basis_decided_by' => 'owner',
            'compliance_reference.cosing_percent_basis_verified' => false,
        ]);

        $decision = app(ReferenceSettings::class)->options()['cosingPercentBasis'];

        $this->assertSame(['basis' => 'w/w', 'origin' => 'owner_decision', 'decidedAt' => '2026-12-07', 'decidedBy' => 'owner', 'verified' => false], array_intersect_key($decision, array_flip(['basis', 'origin', 'decidedAt', 'decidedBy', 'verified'])));

        config(['compliance_reference.cosing_percent_basis' => null]);
        $this->assertNull(app(ReferenceSettings::class)->options()['cosingPercentBasis']);
    }

    /** @param array<string, mixed> $over */
    private function cosing(CosingAnnex $annex, array $over = []): CosingEntry
    {
        $cas = $over['cas_numbers'] ?? ['TEST-R001'];

        return CosingEntry::factory()->create([
            'annex' => $annex, 'cas_numbers' => $cas, 'cas_raw' => implode(' / ', $cas), 'chemical_name' => 'Fictional '.$annex->value, ...$over,
        ]);
    }

    /**
     * @param  list<array{0: string, 1: IfraLimitKind, 2: string|null, 3: string|null}>  $cells  [category, kind, limit, raw text]
     * @param  array<string, mixed>  $over
     */
    private function standard(array $cells, array $over = []): IfraStandard
    {
        $standard = IfraStandard::factory()->create($over);
        foreach ($cells as [$category, $kind, $limit, $raw]) {
            IfraStandardLimit::factory()->create(['ifra_standard_id' => $standard->id, 'category_code' => $category, 'kind' => $kind, 'limit_percent' => $limit, 'raw_text' => $raw]);
        }

        return $standard;
    }

    /** The four annexes (one row each, hand-counted) and two IFRA standards the coverage tests read. */
    private function fixtures(): void
    {
        // Annex II: two CAS numbers => 1 entry, enforceable. Annex II without CAS => cannot evaluate (no identifier).
        $this->cosing(CosingAnnex::II, ['cas_numbers' => ['TEST-R001', 'TEST-R002']]);
        $this->cosing(CosingAnnex::II, ['cas_numbers' => [], 'chemical_name' => 'Fictional unnamed']);
        // Annex III: a plain number (21 rows in the real file look like this), one written "as acid", one scoped to a product text.
        $this->cosing(CosingAnnex::III, ['cas_numbers' => ['TEST-R003'], 'max_concentration_raw' => '0.5 %', 'max_percent' => '0.5']);
        $this->cosing(CosingAnnex::III, ['cas_numbers' => ['TEST-R004'], 'max_concentration_raw' => '2% (acid)', 'max_percent' => null]);
        $this->cosing(CosingAnnex::III, ['cas_numbers' => ['TEST-R005'], 'max_concentration_raw' => '1%', 'max_percent' => '1', 'product_type' => 'Hair products']);
        // Annex V and VI: one plain number each. Annex IV and a removed row are not rules at all.
        $this->cosing(CosingAnnex::V, ['cas_numbers' => ['TEST-R006'], 'max_concentration_raw' => '0.3%', 'max_percent' => '0.3']);
        $this->cosing(CosingAnnex::VI, ['cas_numbers' => ['TEST-R007'], 'max_concentration_raw' => '6 %', 'max_percent' => '6']);
        $this->cosing(CosingAnnex::IV, ['cas_numbers' => ['TEST-R008']]);
        $this->cosing(CosingAnnex::II, ['cas_numbers' => ['TEST-R009'], 'removed_at' => now()]);

        // IFRA: cells limit, limit, see notebox, no restriction => 4 cells, 2 enforceable; and a prohibition-only standard => 1 enforceable.
        $this->standard([
            ['4', IfraLimitKind::Limit, '1.2', '1.2'], ['5A', IfraLimitKind::Limit, '0.8', '0.8'],
            ['5B', IfraLimitKind::SeeNotebox, null, 'See Notebox'], ['10A', IfraLimitKind::NoRestriction, null, 'No restriction'],
        ], ['cas_numbers' => ['TEST-R010'], 'types' => ['restriction']]);
        $this->standard([], ['cas_numbers' => ['TEST-R011'], 'types' => ['prohibition']]);
    }

    public function test_the_rows_endpoint_hands_over_the_rows_of_the_asked_cas_numbers_as_stored(): void
    {
        $this->fixtures();

        $answer = $this->postJson(route('compliance.reference.rows'), ['cas' => ['TEST-R003', 'TEST-R010', 'TEST-R008', 'TEST-R009', 'TEST-R999']])->assertOk()->json();

        // Annex IV and a removed row never come back, and neither does a CAS nobody listed.
        $this->assertCount(1, $answer['rows']['cosing']);
        $this->assertEquals([
            'annex' => 'III', 'casNumbers' => ['TEST-R003'], 'maxPercent' => '0.5', 'maxConcentrationRaw' => '0.5 %', 'productType' => null,
            'documentVersion' => 'SYNTHETIC FIXTURE', 'confidence' => 'L4_regulatory_db', 'retrievedAt' => '2026-12-04', 'removed' => false,
        ], array_intersect_key($answer['rows']['cosing'][0], array_flip(['annex', 'casNumbers', 'maxPercent', 'maxConcentrationRaw', 'productType', 'documentVersion', 'confidence', 'retrievedAt', 'removed'])));

        $this->assertCount(1, $answer['rows']['ifra']);
        $standard = $answer['rows']['ifra'][0];
        $this->assertSame(['TEST-R010'], $standard['casNumbers']);
        $this->assertSame(51, $standard['amendment']);
        $this->assertSame(['10A', '4', '5A', '5B'], array_column($standard['limits'], 'category'));
        $this->assertSame(['no_restriction', 'limit', 'limit', 'see_notebox'], array_column($standard['limits'], 'kind'));
        $this->assertSame([null, '1.2', '0.8', null], array_column($standard['limits'], 'limitPercent'));
    }

    public function test_the_rows_endpoint_carries_the_settings_and_the_category_codes_the_engine_needs(): void
    {
        IfraCategory::factory()->create(['code' => '5A', 'position' => 5]);
        IfraCategory::factory()->create(['code' => '4', 'position' => 4]);
        IfraCategory::factory()->create(['code' => '12', 'position' => 20, 'removed_at' => now()]);

        $answer = $this->postJson(route('compliance.reference.rows'), ['cas' => ['TEST-R999']])->assertOk()->json();

        $this->assertSame(['4', '5A'], $answer['ifraCategories']);
        $this->assertNull($answer['options']['cosingPercentBasis']);
        $this->assertSame('w/w', $answer['options']['ifraPercentBasis']['basis']);
        $this->assertStringContainsString('weight-per-weight', $answer['options']['ifraPercentBasis']['reference']);
        $this->assertSame(['skincare', 'personal_care'], $answer['cosingFamilyGroups']);
    }

    public function test_a_decided_cosing_basis_reaches_the_engine_with_its_reference(): void
    {
        config(['compliance_reference.cosing_percent_basis' => 'w/w', 'compliance_reference.cosing_percent_basis_reference' => 'Owner decision 2026-12-10']);

        $answer = $this->postJson(route('compliance.reference.rows'), ['cas' => ['TEST-R999']])->assertOk()->json();

        $this->assertSame('w/w', $answer['options']['cosingPercentBasis']['basis']);
        $this->assertSame('Owner decision 2026-12-10', $answer['options']['cosingPercentBasis']['reference']);
    }

    public function test_the_rows_endpoint_validates_its_request(): void
    {
        $this->postJson(route('compliance.reference.rows'), [])->assertStatus(422)->assertJsonValidationErrors('cas');
        $this->postJson(route('compliance.reference.rows'), ['cas' => []])->assertStatus(422)->assertJsonValidationErrors('cas');
        $this->postJson(route('compliance.reference.rows'), ['cas' => ['50-00-0"}; drop table']])->assertStatus(422)->assertJsonValidationErrors('cas.0');

        config(['compliance_reference.max_cas_per_request' => 2]);
        $this->postJson(route('compliance.reference.rows'), ['cas' => ['A-1', 'A-2', 'A-3']])->assertStatus(422)->assertJsonValidationErrors('cas');
    }

    public function test_an_unknown_basis_in_the_settings_is_an_error_never_a_guess(): void
    {
        config(['compliance_reference.cosing_percent_basis' => 'v/v']);

        $this->expectException(ReferenceSettingsException::class);
        $this->expectExceptionMessage('v/v');

        app(ReferenceSettings::class)->options();
    }

    public function test_the_coverage_counts_what_the_engine_enforces_with_the_cosing_basis_undecided(): void
    {
        $this->fixtures();

        $coverage = app(ReferenceCoverageService::class)->summary();
        $tally = collect($coverage['tally'])->keyBy(fn (array $row): string => $row['dataset'].':'.$row['group']);

        // Annex II: 2 entries read (the removed row is not read, Annex IV is not a rule annex): 1 enforceable, 1 without CAS.
        $this->assertSame(2, $tally['cosing:II']['rows']);
        $this->assertSame(1, $tally['cosing:II']['enforceable']);
        $this->assertEquals(['reference.no_cas_identifier' => 1], $tally['cosing:II']['cannotEvaluate']);
        // Annex III: 3 rows and none enforceable while the basis is undecided; the "as acid" and the scoped row keep their own reasons.
        $this->assertSame(0, $tally['cosing:III']['enforceable']);
        $this->assertEquals(['reference.basis_qualified' => 1, 'reference.basis_unknown' => 1, 'reference.product_scope_unmapped' => 1], $tally['cosing:III']['cannotEvaluate']);
        $this->assertEquals(['reference.basis_unknown' => 1], $tally['cosing:V']['cannotEvaluate']);
        $this->assertEquals(['reference.basis_unknown' => 1], $tally['cosing:VI']['cannotEvaluate']);
        // IFRA: 4 cells (2 limits enforced, 1 notebox, 1 no restriction) and 1 prohibition standard.
        $this->assertSame(4, $tally['ifra:limits']['rows']);
        $this->assertSame(2, $tally['ifra:limits']['enforceable']);
        $this->assertSame(1, $tally['ifra:limits']['noRestriction']);
        $this->assertEquals(['reference.ifra_see_notebox' => 1], $tally['ifra:limits']['cannotEvaluate']);
        $this->assertSame(1, $tally['ifra:standards']['enforceable']);
        // Rules: Annex II 2 CAS + IFRA 2 cells + 1 prohibition = 5. Gaps: 1 + 3 + 1 + 1 + 1 = 7.
        $this->assertSame(5, $coverage['rules']);
        $this->assertSame(7, $coverage['gaps']);
        $this->assertNull($coverage['settings']['cosingPercentBasis']);
        $this->assertSame('w/w', $coverage['settings']['ifraPercentBasis']['basis']);
        $this->assertSame(['SYNTHETIC FIXTURE'], $coverage['imports']['cosing']);
    }

    public function test_deciding_the_cosing_basis_turns_the_plain_numbers_into_rules(): void
    {
        $this->fixtures();
        config(['compliance_reference.cosing_percent_basis' => 'w/w', 'compliance_reference.cosing_percent_basis_reference' => 'Owner decision']);

        $coverage = app(ReferenceCoverageService::class)->summary();
        $tally = collect($coverage['tally'])->keyBy(fn (array $row): string => $row['dataset'].':'.$row['group']);

        $this->assertSame(1, $tally['cosing:III']['enforceable']);
        $this->assertEquals(['reference.basis_qualified' => 1, 'reference.product_scope_unmapped' => 1], $tally['cosing:III']['cannotEvaluate']);
        $this->assertSame(1, $tally['cosing:V']['enforceable']);
        $this->assertSame(1, $tally['cosing:VI']['enforceable']);
        $this->assertSame(8, $coverage['rules']);
        $this->assertSame(4, $coverage['gaps']);
        $this->assertSame('Owner decision', $coverage['settings']['cosingPercentBasis']['reference']);
    }

    public function test_the_coverage_is_cached_until_the_data_or_a_setting_changes(): void
    {
        $this->fixtures();
        $service = app(ReferenceCoverageService::class);
        $first = $service->summary();

        $this->cosing(CosingAnnex::II, ['cas_numbers' => ['TEST-R020']]);
        $second = $service->summary();

        $this->assertSame($first['rules'] + 1, $second['rules']);
    }

    public function test_the_coverage_screen_is_handed_the_summary(): void
    {
        $this->fixtures();

        $this->get(route('compliance.reference.coverage'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Compliance/ReferenceCoverage')
            ->where('coverage.rules', 5)
            ->where('coverage.gaps', 7)
            ->where('coverage.settings.cosingPercentBasis', null)
            ->has('coverage.tally', 6)
            ->has('coverage.samples')
            ->where('coverage.substances.0.dataset', 'cosing'));
    }

    public function test_the_coverage_screen_is_empty_before_any_import(): void
    {
        $this->get(route('compliance.reference.coverage'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('coverage.rules', 0)
            ->where('coverage.gaps', 0)
            ->has('coverage.tally', 0));
    }
}
