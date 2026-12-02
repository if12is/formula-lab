<?php

namespace Tests\Feature\Purchase;

use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** G-06: the "actual purchase prices" tab of the material page: the lines, how each was treated, the average, and the list controls. */
class MaterialPurchaseTabTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCT = '11111111-1111-4111-8111-111111111111';

    private const CHEM = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const PACK = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private TradeMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();
        $tenant = Tenant::factory()->create();
        SanadProduct::factory()->create(['uuid' => self::PRODUCT, 'tenant_id' => $tenant->id, 'uom' => 'كجم', 'units' => [['uom_name' => 'جركن 25 كجم', 'conversion_factor' => '25.000000']]]);
        SanadSupplier::factory()->create(['uuid' => self::CHEM, 'tenant_id' => $tenant->id, 'name' => 'مورد الكيماويات']);
        SanadSupplier::factory()->create(['uuid' => self::PACK, 'tenant_id' => $tenant->id, 'name' => 'مصنع العبوات']);
        $this->material = TradeMaterial::factory()->create(['tenant_id' => $tenant->id, 'sanad_product_uuid' => self::PRODUCT]);
        $this->line(['sanad_supplier_uuid' => self::CHEM, 'purchase_date' => '2026-10-05', 'purchase_uom' => 'جركن 25 كجم', 'quantity' => '2.00', 'received_quantity' => '2.00', 'unit_cost' => '1287.50', 'invoice_number' => 'PUR-1']);
        $this->line(['sanad_supplier_uuid' => self::PACK, 'purchase_date' => '2026-11-10', 'purchase_uom' => 'كجم', 'quantity' => '100.00', 'received_quantity' => '100.00', 'unit_cost' => '56.00', 'invoice_number' => 'PUR-2']);
        $this->line(['sanad_supplier_uuid' => self::PACK, 'purchase_date' => '2026-11-12', 'purchase_status' => 'cancelled', 'purchase_uom' => 'كجم', 'quantity' => '9.00', 'unit_cost' => '1.00', 'invoice_number' => 'PUR-3']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function line(array $attributes): SanadPurchaseLine
    {
        return SanadPurchaseLine::factory()->create($attributes + ['tenant_id' => $this->material->tenant_id, 'sanad_product_uuid' => self::PRODUCT, 'sanad_uuid' => (string) Str::uuid()]);
    }

    private function tab(string $query = ''): TestResponse
    {
        return $this->get('/materials/'.$this->material->id.'?tab=purchase_prices'.$query);
    }

    public function test_it_shows_the_average_with_its_tree_and_every_line_with_its_treatment(): void
    {
        $this->tab()->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Materials/Show')
            ->where('tab', 'purchase_prices')
            ->where('purchasePrices.summary.linked', true)
            ->where('purchasePrices.summary.ok', true)
            ->where('purchasePrices.summary.price.value', '54.5')
            ->where('purchasePrices.summary.display_price', '54.50')
            ->where('purchasePrices.summary.counts', ['used' => 2, 'excluded' => 1, 'missing' => 0])
            ->has('purchasePrices.summary.trace.inputs', 2)
            ->has('purchasePrices.list.rows', 3)
            ->where('purchasePrices.list.rows.0.invoice_number', 'PUR-3')
            ->where('purchasePrices.list.rows.0.verdict', 'excluded')
            ->where('purchasePrices.list.rows.0.reason', 'purchase.excluded_cancelled')
            ->where('purchasePrices.list.rows.1.supplier', 'مصنع العبوات')
            ->where('purchasePrices.list.rows.1.price_per_kg', '56')
            ->where('purchasePrices.list.rows.2.kg', '50'));
    }

    public function test_the_window_is_the_date_filter_and_changes_the_average(): void
    {
        $this->tab('&purchase_date_from=2026-11-01')->assertInertia(fn (Assert $page) => $page
            ->where('purchasePrices.summary.price.value', '56')
            ->where('purchasePrices.summary.window', ['from' => '2026-11-01', 'to' => null])
            ->has('purchasePrices.list.rows', 2));
    }

    public function test_search_supplier_and_treatment_filters_choose_the_rows_but_not_the_average(): void
    {
        $this->tab('&search=PUR-1')->assertInertia(fn (Assert $page) => $page->has('purchasePrices.list.rows', 1)->where('purchasePrices.summary.price.value', '54.5'));
        $this->tab('&supplier='.self::CHEM)->assertInertia(fn (Assert $page) => $page->has('purchasePrices.list.rows', 1)->where('purchasePrices.list.rows.0.invoice_number', 'PUR-1'));
        $this->tab('&treatment=excluded')->assertInertia(fn (Assert $page) => $page->has('purchasePrices.list.rows', 1)->where('purchasePrices.list.rows.0.invoice_number', 'PUR-3'));
        $this->tab('&status=received&sort=unit_cost&dir=desc')->assertInertia(fn (Assert $page) => $page->has('purchasePrices.list.rows', 2)->where('purchasePrices.list.rows.0.invoice_number', 'PUR-1'));
        $this->tab()->assertInertia(fn (Assert $page) => $page
            ->where('purchasePrices.list.schema.filters.0.key', 'supplier')
            ->has('purchasePrices.list.schema.filters.0.options', 2)
            ->where('purchasePrices.list.schema.defaults', ['sort' => 'date', 'dir' => 'desc', 'per' => 25]));
    }

    public function test_the_prop_is_only_read_when_the_tab_is_asked_for(): void
    {
        $version = null;
        $this->get('/materials/'.$this->material->id)->assertOk()->assertInertia(function (Assert $page) use (&$version): void {
            $page->missing('purchasePrices');
            $version = $page->toArray()['version'];
        });

        $reload = $this->get('/materials/'.$this->material->id.'?tab=purchase_prices', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Inertia-Partial-Component' => 'Materials/Show', 'X-Inertia-Partial-Data' => 'purchasePrices'])->assertOk();

        $this->assertSame('54.5', $reload->json('props.purchasePrices.summary.price.value'));
    }

    public function test_an_unlinked_material_and_a_material_with_no_purchases_say_so(): void
    {
        $unlinked = TradeMaterial::factory()->create();
        $this->get('/materials/'.$unlinked->id.'?tab=purchase_prices')->assertInertia(fn (Assert $page) => $page
            ->where('purchasePrices.summary.linked', false)->where('purchasePrices.summary.missing.0.reason', 'purchase.not_linked')->has('purchasePrices.list.rows', 0));

        SanadPurchaseLine::query()->delete();
        $this->tab()->assertInertia(fn (Assert $page) => $page
            ->where('purchasePrices.summary.linked', true)->where('purchasePrices.summary.ok', false)->where('purchasePrices.summary.price', null)
            ->where('purchasePrices.summary.missing.0.reason', 'purchase.no_purchases')->has('purchasePrices.list.rows', 0));
    }
}
