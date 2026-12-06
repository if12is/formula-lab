<?php

namespace Tests\Feature\ReferenceData;

use App\Models\ObfProduct;
use App\Models\ObfProductIngredient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** E-09: the Open Beauty Facts tab of the reference-data screen and its ListFilters (brand, category, ingredient, position, status). SYNTHETIC rows. */
class ObfListTest extends TestCase
{
    use RefreshDatabase;

    private function show(array $query = []): TestResponse
    {
        return $this->get(route('reference-data.show', ['view' => 'obf'] + $query));
    }

    private function product(string $name, string $brand, string $category, array $ingredients, array $extra = []): ObfProduct
    {
        $product = ObfProduct::factory()->create(['name' => $name, 'brand' => $brand, 'brands_raw' => $brand, 'category' => $category, 'categories' => [$category], 'ingredient_count' => count($ingredients)] + $extra);

        foreach ($ingredients as $index => $ingredient) {
            ObfProductIngredient::factory()->create(['obf_product_id' => $product->id, 'position' => $index + 1, 'name' => $ingredient]);
        }

        return $product;
    }

    private function seed3(): void
    {
        $this->product('Synthetic shampoo', 'Alpha Brand', 'en:synthetic-shampoos', ['Aqua', 'Glycerin', 'Parfum']);
        $this->product('Synthetic lotion', 'Beta Brand', 'en:synthetic-lotions', ['Aqua', 'Cetyl alcohol', 'Glycerin', 'Phenoxyethanol', 'Parfum', 'Citric acid']);
        $this->product('Synthetic gone', 'Alpha Brand', 'en:synthetic-shampoos', ['Aqua'], ['removed_at' => '2026-12-01 00:00:00']);
    }

    public function test_the_tab_renders_empty_but_complete_before_any_import(): void
    {
        $this->show()->assertOk()->assertInertia(fn (Assert $page) => $page->component('ReferenceData/Index')->where('view', 'obf')->has('list.schema')->has('list.rows', 0)
            ->where('sources', [])->where('importCommand', 'php artisan etl:obf')->where('tabs.6.value', 'obf')->where('tabs.6.count', 0)
            ->where('licence.share_alike', true)->where('licence.confidence', 'L6_community'));
    }

    public function test_rows_carry_the_pack_order_the_source_the_confidence_and_a_count_of_current_products(): void
    {
        $this->seed3();

        $this->show(['search' => 'lotion'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)
            ->where('list.rows.0.ingredients.1', ['position' => 2, 'name' => 'Cetyl alcohol'])
            ->where('list.rows.0.ingredient_count', 6)->where('list.rows.0.category_label', 'synthetic lotions')
            ->where('list.rows.0.confidence', 'L6_community')->where('tabs.6.count', 2));
    }

    public function test_search_reaches_the_name_the_brand_the_barcode_and_the_ingredients(): void
    {
        $this->seed3();
        $code = ObfProduct::query()->where('name', 'Synthetic lotion')->sole()->code;

        $this->show(['search' => 'beta'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.name', 'Synthetic lotion'));
        $this->show(['search' => $code])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.name', 'Synthetic lotion'));
        $this->show(['search' => 'cetyl'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.name', 'Synthetic lotion'));
        $this->show(['search' => 'glycerin'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
    }

    public function test_brand_category_and_status_filters_and_their_options(): void
    {
        $this->seed3();

        $this->show(['brand' => 'Alpha Brand'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2), 'the list keeps removed products until the status filter says otherwise');
        $this->show(['brand' => 'Alpha Brand', 'status' => 'current'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.name', 'Synthetic shampoo'));
        $this->show(['category' => 'en:synthetic-lotions'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
        $this->show(['status' => 'removed'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.removed', true));
        $this->show()->assertInertia(fn (Assert $page) => $page
            ->where('list.schema.filters.0.options.0', ['value' => 'Alpha Brand', 'label' => 'Alpha Brand'])
            ->where('list.schema.filters.1.options.0', ['value' => 'en:synthetic-lotions', 'label' => 'synthetic lotions']));
    }

    public function test_the_ingredient_filter_and_the_position_it_must_hold(): void
    {
        $this->seed3();

        $this->show(['ingredient' => 'glycerin'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2), 'any case, anywhere on the pack');
        $this->show(['ingredient' => 'Glycerin', 'position' => '3'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $this->show(['ingredient' => 'Glycerin', 'position' => '1'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 0));
        $this->show(['ingredient' => 'Aqua', 'position' => '1'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 3));
        $this->show(['ingredient' => 'Parfum', 'position' => '3'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.name', 'Synthetic shampoo'));
        $this->show(['ingredient' => 'Parfum', 'position' => '5'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $this->show(['position' => '1'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 3), 'a position without an ingredient narrows nothing');
        $this->show(['position' => '4'])->assertInertia(fn (Assert $page) => $page->where('list.applied.filters', []), 'an unknown position is ignored');
    }

    public function test_the_ingredient_options_are_the_most_used_names_of_current_products_only(): void
    {
        $this->seed3();

        $this->getJson(route('reference-data.obf.ingredients'))->assertOk()->assertJsonPath('0', ['value' => 'Aqua', 'label' => 'Aqua (2)'])->assertJsonCount(6);
    }

    public function test_sorting_and_paging_are_whitelisted(): void
    {
        $this->seed3();

        $this->show(['sort' => 'ingredients', 'dir' => 'desc', 'status' => 'current'])->assertInertia(fn (Assert $page) => $page->where('list.rows.0.name', 'Synthetic lotion'));
        $this->show(['sort' => 'secret_column'])->assertOk()->assertInertia(fn (Assert $page) => $page->where('list.applied.sort', 'name'));
        $this->show(['per' => '10'])->assertInertia(fn (Assert $page) => $page->where('list.meta.per_page', 10));
    }
}
