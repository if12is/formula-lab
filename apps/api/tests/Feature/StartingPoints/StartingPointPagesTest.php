<?php

namespace Tests\Feature\StartingPoints;

use App\Models\ProductFamily;
use App\Models\StartingFormula;
use Database\Seeders\StartingPointSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StartingPointPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StartingPointSeeder::class);
    }

    public function test_the_list_offers_the_filters_the_screen_needs_and_every_row_carries_its_source(): void
    {
        $this->get(route('starting-points.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('StartingPoints/Index')
            ->where('list.schema.filters.0.key', 'family')
            ->where('list.schema.filters.1.key', 'role')
            ->where('list.schema.filters.2.key', 'source')
            ->where('list.schema.filters.3.key', 'confidence')
            ->where('list.schema.filters.4.key', 'basis')
            ->has('list.rows.0.source.title')
            ->has('list.rows.0.quote')
            ->has('list.rows.0.locator')
            ->has('list.rows.0.confidence'));
    }

    public function test_the_confidence_filter_never_offers_an_estimate(): void
    {
        $this->get(route('starting-points.index'))->assertInertia(function (Assert $page) {
            $values = collect($page->toArray()['props']['list']['schema']['filters'])->firstWhere('key', 'confidence')['options'];
            $this->assertNotContains('L7_estimate', array_column($values, 'value'));
            $this->assertContains('L4_regulatory_db', array_column($values, 'value'));
        });
    }

    public function test_filtering_by_family_and_role_narrows_to_that_families_ranges(): void
    {
        $alcohol = ProductFamily::query()->where('code', 'alcohol_disinfectant')->sole();

        $this->get(route('starting-points.index', ['family' => $alcohol->id]))->assertInertia(fn (Assert $page) => $page->where('list.meta.total', 4));
        $this->get(route('starting-points.index', ['family' => $alcohol->id, 'role' => 'humectant']))->assertInertia(fn (Assert $page) => $page
            ->where('list.meta.total', 1)
            ->where('list.rows.0.material_class', 'Glycerol')
            ->where('list.rows.0.typical', '1.45')
            ->where('list.rows.0.basis', 'vv'));
    }

    public function test_filtering_by_basis_confidence_and_search_in_the_sources_words(): void
    {
        $this->get(route('starting-points.index', ['basis' => 'vv']))->assertInertia(fn (Assert $page) => $page->where('list.meta.total', 3));
        $this->get(route('starting-points.index', ['confidence' => 'L5_reference']))->assertInertia(fn (Assert $page) => $page->where('list.meta.total', 126));
        $this->get(route('starting-points.index', ['search' => 'phenoxyethanol', 'family' => ProductFamily::query()->where('code', 'shampoo')->value('id')]))->assertInertia(fn (Assert $page) => $page
            ->where('list.meta.total', 1)->where('list.rows.0.max', '1'));
    }

    public function test_a_value_outside_the_whitelist_is_ignored_not_trusted(): void
    {
        $total = null;
        $this->get(route('starting-points.index'))->assertInertia(function (Assert $page) use (&$total) {
            $total = $page->toArray()['props']['list']['meta']['total'];
        });

        $this->assertGreaterThan(0, $total);
        $this->get(route('starting-points.index', ['role' => 'unobtainium', 'sort' => 'password']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('list.meta.total', $total));
    }

    public function test_the_coverage_counts_template_roles_with_and_without_a_sourced_range_honestly(): void
    {
        $this->get(route('starting-points.index'))->assertInertia(function (Assert $page) {
            $coverage = collect($page->toArray()['props']['coverage'])->keyBy('code');

            // shampoo_basic has 9 roles; water, fragrance and colorant have no sourced range, the other 6 do (SP-2: HERA, CPDat, CosIng).
            $this->assertSame([9, 6], [$coverage['shampoo']['roles'], $coverage['shampoo']['sourced']]);
            $this->assertEqualsCanonicalizing(['water', 'fragrance', 'colorant'], $coverage['shampoo']['unsourced_roles']);
            $this->assertSame([8, 5], [$coverage['dish_liquid']['roles'], $coverage['dish_liquid']['sourced']]);
            $this->assertSame(['alcohol_active', 'humectant'], $coverage['alcohol_disinfectant']['sourced_roles']);
            $this->assertTrue($coverage['alcohol_disinfectant']['has_formula']);
            $this->assertFalse($coverage['shampoo']['has_formula']);
            // A family with no template has no template roles, but still shows the ranges recorded for it.
            $this->assertSame([0, 0], [$coverage['sunscreen']['roles'], $coverage['sunscreen']['sourced']]);
            $this->assertSame(46, $coverage['sunscreen']['ranges']);
        });
    }

    public function test_the_formulas_follow_the_family_filter_and_say_when_they_cannot_be_imported(): void
    {
        $this->get(route('starting-points.index'))->assertInertia(fn (Assert $page) => $page->has('formulas', 2));
        $this->get(route('starting-points.index', ['family' => ProductFamily::query()->where('code', 'shampoo')->value('id')]))->assertInertia(fn (Assert $page) => $page->has('formulas', 0));
        $this->get(route('starting-points.index', ['family' => ProductFamily::query()->where('code', 'alcohol_disinfectant')->value('id')]))->assertInertia(fn (Assert $page) => $page
            ->has('formulas', 2)
            ->where('formulas.0.importable', false)
            ->where('formulas.0.not_importable_reason', 'volume_basis')
            ->where('formulas.0.extra_lines.0.name', 'Hydrogen peroxide')
            ->where('formulas.0.status', 'suggestion'));
    }

    public function test_the_page_can_hold_a_suggestion_without_a_family_filter_when_a_formula_exists_for_another_family(): void
    {
        StartingFormula::factory()->create(['code' => 'fixture_a']);

        $this->get(route('starting-points.index'))->assertInertia(fn (Assert $page) => $page->has('formulas', 3));
    }
}
