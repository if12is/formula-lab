<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\IfraLimitKind;
use App\Enums\ReferenceData\ReferenceView;
use App\Models\CosingEntry;
use App\Models\IfraCategory;
use App\Models\IfraProductType;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Support\Translations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** E-01 / E-07 / E-13: the read-only reference-data screen. SYNTHETIC rows only. */
class ReferenceDataPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_redirects_to_the_cosing_tab(): void
    {
        $this->get(route('reference-data.index'))->assertRedirect(route('reference-data.show', ['view' => 'cosing']));
    }

    public function test_an_unknown_tab_is_a_404(): void
    {
        $this->get('/reference-data/nonsense')->assertNotFound();
    }

    public function test_the_page_is_empty_but_complete_before_any_import(): void
    {
        $this->get(route('reference-data.show', ['view' => 'cosing']))->assertInertia(fn (Assert $page) => $page
            ->component('ReferenceData/Index')
            ->where('view', 'cosing')
            ->has('tabs', count(ReferenceView::cases()))
            ->where('tabs.0.count', 0)
            ->has('list.rows', 0)
            ->has('licence')
            ->where('importCommand', 'php artisan etl:cosing'));
    }

    public function test_the_cosing_list_searches_by_name_and_cas_and_filters_by_annex_and_status(): void
    {
        CosingEntry::factory()->create(['chemical_name' => 'Synthetic alpha', 'cas_raw' => '50-00-0', 'cas_numbers' => ['50-00-0'], 'annex' => CosingAnnex::III]);
        CosingEntry::factory()->create(['chemical_name' => 'Synthetic beta', 'annex' => CosingAnnex::V]);
        CosingEntry::factory()->create(['chemical_name' => 'Synthetic gone', 'annex' => CosingAnnex::V, 'removed_at' => '2026-12-01 00:00:00']);
        $show = fn (array $query) => $this->get(route('reference-data.show', ['view' => 'cosing'] + $query));

        $show([])->assertInertia(fn (Assert $page) => $page->has('list.rows', 3)->where('tabs.0.count', 2));
        $show(['search' => 'alpha'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.annex', 'III'));
        $show(['search' => '50-00-0'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $show(['annex' => 'V'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $show(['annex' => 'V', 'status' => 'removed'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $show(['cas' => 'with'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
    }

    public function test_the_ifra_list_filters_by_category_and_shows_a_missing_limit_as_missing(): void
    {
        $one = IfraStandard::factory()->create(['name' => 'Synthetic limited']);
        IfraStandardLimit::factory()->create(['ifra_standard_id' => $one->id, 'category_code' => '4', 'kind' => IfraLimitKind::Limit, 'limit_percent' => '2.2']);
        $two = IfraStandard::factory()->create(['name' => 'Synthetic prohibited']);
        IfraStandardLimit::factory()->create(['ifra_standard_id' => $two->id, 'category_code' => '4', 'kind' => IfraLimitKind::NotStated, 'limit_percent' => null]);

        $show = fn (array $query) => $this->get(route('reference-data.show', ['view' => 'ifra'] + $query));

        $show([])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2)->where('tabs.1.count', 2));
        $show(['category' => '4'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.name', 'Synthetic limited'));
        $show(['search' => 'prohibited'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
    }

    public function test_the_categories_tab_lists_product_types_and_the_category_wording(): void
    {
        IfraCategory::factory()->create(['code' => '4', 'group_code' => '4', 'description' => 'Synthetic wording', 'position' => 4]);
        IfraCategory::factory()->create(['code' => '9', 'group_code' => '9', 'description' => 'Synthetic wording nine', 'position' => 9]);
        IfraProductType::factory()->create(['category_code' => '4', 'product_type' => 'Synthetic deodorant']);
        IfraProductType::factory()->create(['category_code' => '9', 'product_type' => 'Synthetic soap']);

        $show = fn (array $query) => $this->get(route('reference-data.show', ['view' => 'categories'] + $query));

        $show([])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2)->has('categories', 2)->where('importCommand', 'php artisan etl:ifra --only=categories'));
        $show(['category' => '9'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $show(['search' => 'deodorant'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
    }

    public function test_the_filter_labels_are_filled_and_the_frontend_placeholders_are_in_the_dictionary(): void
    {
        app()->setLocale('en');
        $dictionary = Translations::for('en');
        $this->assertSame('Cat {code}', $dictionary['reference_data.ifra.category']);
        $this->assertSame('new {new}, changed {changed}, removed {removed}', $dictionary['reference_data.source.changes']);

        $this->get(route('reference-data.show', ['view' => 'ifra']))->assertInertia(fn (Assert $page) => $page
            ->where('list.schema.filters.0.options.0.label', fn ($label) => ! str_contains((string) $label, '{')));
    }

    public function test_the_page_is_read_only(): void
    {
        $this->post('/reference-data/cosing')->assertStatus(405);
        $this->delete('/reference-data/cosing')->assertStatus(405);
    }
}
