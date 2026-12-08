<?php

namespace Tests\Feature\Packaging;

use App\Enums\Confidence;
use App\Enums\ItemKind;
use App\Models\PackagingBom;
use App\Models\PackagingBomLine;
use App\Models\Source;
use App\Models\TradeMaterial;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * H-06 / H-07: the fill spec of a packaging BOM (nominal, overfill %, headspace %, measured density with its source) and the engine's actual
 * fill, mL and g, and container check. Every number below is a TEST INPUT, not a standard value: 100 mL + 3 % = 103 mL; 103 x 1.02 = 105.06 g;
 * 120 mL brimful - 10 % headspace = 108 usable => margin +5.
 */
class PackagingBomFillTest extends TestCase
{
    use RefreshDatabase;

    private Source $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = Source::factory()->create(['title' => 'Lab density sheet 12', 'retrieved_at' => '2026-11-01']);
    }

    /** @return array<string, mixed> */
    private function fillData(array $override = []): array
    {
        return [
            'fill_nominal_ml' => '100', 'fill_overfill_pct' => '3', 'fill_headspace_pct' => '10',
            'product_density_g_ml' => '1.02', 'density_source_id' => $this->source->id, 'density_confidence' => 'L1_coa_batch',
            ...$override,
        ];
    }

    private function bomWithContainer(?string $brimful = '120'): PackagingBom
    {
        $bom = PackagingBom::factory()->create();
        $spec = $brimful === null ? [] : ['brimful_capacity_ml' => $brimful, 'packaging_source_id' => $this->source->id, 'packaging_confidence' => Confidence::L2SupplierTds];
        $bottle = TradeMaterial::factory()->packaging(ItemKind::Container)->create(['trade_name' => 'Bottle 100', ...$spec]);
        PackagingBomLine::query()->create(['packaging_bom_id' => $bom->id, 'trade_material_id' => $bottle->id, 'level' => 'unit']);

        return $bom;
    }

    /** @return array<string, mixed> */
    private function fill(PackagingBom $bom): array
    {
        return $this->getJson(route('packaging.boms.fill.show', $bom))->assertOk()->json();
    }

    public function test_the_fill_spec_is_saved_and_shown_on_the_bom_page_with_the_density_source(): void
    {
        $bom = PackagingBom::factory()->create();

        $this->put(route('packaging.boms.fill.update', $bom), $this->fillData())->assertSessionHasNoErrors()->assertSessionHas('success', __('packaging.bom.fill.saved'));

        $bom->refresh();
        $this->assertSame(['100.0000', '3.000000', '10.000000', '1.020000'], [$bom->fill_nominal_ml, $bom->fill_overfill_pct, $bom->fill_headspace_pct, $bom->product_density_g_ml]);
        $this->assertSame(Confidence::L1CoaBatch, $bom->density_confidence);

        $this->get(route('packaging.boms.show', $bom))->assertInertia(fn (Assert $page) => $page
            ->where('bom.fill.nominal_ml', '100')
            ->where('bom.fill.overfill_pct', '3')
            ->where('bom.fill.density_g_ml', '1.02')
            ->where('bom.fill.density_source_title', 'Lab density sheet 12')
            ->where('bom.fill.density_confidence', 'L1_coa_batch')
            ->where('urls.fill', route('packaging.boms.fill.show', $bom, false)));
    }

    public function test_an_empty_figure_stays_null_and_a_zero_overfill_is_a_value(): void
    {
        $bom = PackagingBom::factory()->create();

        $this->put(route('packaging.boms.fill.update', $bom), ['fill_nominal_ml' => '250', 'fill_overfill_pct' => '0'])->assertSessionHasNoErrors();

        $bom->refresh();
        $this->assertSame('0.000000', $bom->fill_overfill_pct);
        $this->assertNull($bom->fill_headspace_pct);
        $this->assertNull($bom->product_density_g_ml);
        $this->assertNull($bom->density_source_id);
    }

    public function test_a_density_needs_its_source_and_confidence_and_every_figure_is_range_checked(): void
    {
        $bom = PackagingBom::factory()->create();
        $url = route('packaging.boms.fill.update', $bom);

        $this->put($url, ['product_density_g_ml' => '1.02'])->assertSessionHasErrors(['density_source_id', 'density_confidence']);
        $this->put($url, $this->fillData(['product_density_g_ml' => '0']))->assertSessionHasErrors('product_density_g_ml');
        $this->put($url, $this->fillData(['fill_nominal_ml' => '0']))->assertSessionHasErrors('fill_nominal_ml');
        $this->put($url, $this->fillData(['fill_overfill_pct' => '-1']))->assertSessionHasErrors('fill_overfill_pct');
        $this->put($url, $this->fillData(['fill_headspace_pct' => '100.5']))->assertSessionHasErrors('fill_headspace_pct');
        $this->put($url, $this->fillData(['density_confidence' => 'L9']))->assertSessionHasErrors('density_confidence');
        $this->assertNull($bom->fresh()->fill_nominal_ml);
    }

    public function test_a_source_without_a_density_is_not_kept(): void
    {
        $bom = PackagingBom::factory()->create();

        $this->put(route('packaging.boms.fill.update', $bom), ['fill_nominal_ml' => '100', 'density_source_id' => $this->source->id, 'density_confidence' => 'L1_coa_batch'])->assertSessionHasNoErrors();

        $this->assertNull($bom->fresh()->density_source_id);
        $this->assertNull($bom->fresh()->density_confidence);
    }

    public function test_the_table_refuses_a_density_without_its_source(): void
    {
        $bom = PackagingBom::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('packaging_boms')->where('id', $bom->id)->update(['product_density_g_ml' => '1.02']);
    }

    public function test_the_engine_gives_the_actual_fill_in_ml_and_g_and_the_container_check(): void
    {
        $bom = $this->bomWithContainer('120');
        $this->put(route('packaging.boms.fill.update', $bom), $this->fillData())->assertSessionHasNoErrors();

        $answer = $this->fill($bom);

        $this->assertSame('ok', $answer['state']);
        $this->assertSame(['103', '103', '105.06'], [$answer['actual']['value'], $answer['volume_ml']['value'], $answer['mass_g']['value']]);
        $this->assertSame('3', $answer['overfill']['value']);
        $this->assertSame(['PASS', '12', '108', '5'], [$answer['check']['status'], $answer['check']['headspace_ml']['value'], $answer['check']['usable_ml']['value'], $answer['check']['margin_ml']['value']]);
        $this->assertSame('Bottle 100', $answer['container']['name']);
        $this->assertSame([], $answer['missing']);
        $this->assertSame('Lab density sheet 12', $answer['density']['source_title']);
    }

    public function test_an_overfill_that_does_not_fit_the_container_fails_the_check(): void
    {
        $bom = $this->bomWithContainer('110');
        $this->put(route('packaging.boms.fill.update', $bom), $this->fillData())->assertSessionHasNoErrors();

        $answer = $this->fill($bom);

        $this->assertSame(['FAIL', '-4'], [$answer['check']['status'], $answer['check']['margin_ml']['value']]);
    }

    public function test_without_an_overfill_nothing_is_guessed(): void
    {
        $bom = $this->bomWithContainer('120');
        $this->put(route('packaging.boms.fill.update', $bom), $this->fillData(['fill_overfill_pct' => '']))->assertSessionHasNoErrors();

        $answer = $this->fill($bom);

        $this->assertSame('incomplete', $answer['state']);
        $this->assertNull($answer['actual']);
        $this->assertNull($answer['mass_g']);
        $this->assertNull($answer['check']);
        $this->assertSame(['overfillPct'], array_column($answer['missing'], 'property'));
        $this->assertSame(__('packaging.bom.gap_subjects.overfillPct'), $answer['missing'][0]['subject']);
    }

    public function test_without_a_density_or_capacity_the_gaps_are_named_and_no_pass_is_shown(): void
    {
        $bom = $this->bomWithContainer(null);
        $this->put(route('packaging.boms.fill.update', $bom), ['fill_nominal_ml' => '100', 'fill_overfill_pct' => '3', 'fill_headspace_pct' => '10'])->assertSessionHasNoErrors();

        $answer = $this->fill($bom);

        $this->assertSame('incomplete', $answer['state']);
        $this->assertSame('103', $answer['actual']['value']);
        $this->assertNull($answer['mass_g']);
        $this->assertSame('UNKNOWN', $answer['check']['status']);
        $this->assertEqualsCanonicalizing(['productDensity', 'brimfulMl'], array_unique(array_column($answer['missing'], 'property')));
    }

    public function test_a_bom_with_no_container_names_the_missing_capacity(): void
    {
        $bom = PackagingBom::factory()->create();
        $this->put(route('packaging.boms.fill.update', $bom), $this->fillData())->assertSessionHasNoErrors();

        $answer = $this->fill($bom);

        $this->assertNull($answer['container']);
        $this->assertSame('UNKNOWN', $answer['check']['status']);
        $this->assertSame(['brimfulMl'], array_column($answer['missing'], 'property'));
    }

    public function test_without_a_nominal_volume_the_state_is_empty_and_the_gap_is_named(): void
    {
        $bom = PackagingBom::factory()->create();

        $answer = $this->fill($bom);

        $this->assertSame('empty', $answer['state']);
        $this->assertSame(['nominal'], array_column($answer['missing'], 'property'));
    }

    public function test_the_fill_texts_exist_in_both_languages(): void
    {
        foreach (['ar', 'en'] as $locale) {
            foreach (['packaging.bom.fill.title', 'packaging.bom.fill.status.PASS', 'packaging.bom.fill.form.submit', 'packaging.bom.gap_subjects.overfillPct', 'engine.fill.volume_required'] as $key) {
                $this->assertTrue(Lang::hasForLocale($key, $locale), "$locale $key");
            }
        }
    }
}
