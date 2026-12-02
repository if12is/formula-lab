<?php

namespace Tests\Feature\Purchase;

use App\Enums\Landed\PriceBasis;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Costing\CostReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCostedFormulas;
use Tests\TestCase;

/**
 * G-06: the cost report uses the actual purchase price only when it is chosen; the default stays the stored quotes, and a material with
 * no usable purchase is a named gap, never priced from its quote. TEST-FIXTURE: A 60 % at 8.00 bought, B 40 % at 25 (quote) = 4.8 + 10.
 */
class CostReportPurchaseBasisTest extends TestCase
{
    use BuildsCostedFormulas, RefreshDatabase;

    public function test_the_default_basis_is_the_stored_quotes_and_the_purchases_basis_is_explicit(): void
    {
        $formula = $this->costedProduct(Tenant::factory()->create()->id);
        $version = $formula->versions()->firstOrFail();
        $this->purchase($this->materialA, '100', '8.00');

        $default = app(CostReportService::class)->report($formula, $version);
        $this->assertSame('quote', $default['price_basis']);
        $this->assertSame('16', $default['total']['value']);

        $bought = app(CostReportService::class)->report($formula, $version, PriceBasis::Purchases);
        $this->assertSame('purchases', $bought['price_basis']);
        $this->assertSame('invoice', $bought['lines'][0]['quote']['origin']);
        $this->assertSame('8', $bought['lines'][0]['quote']['amount']);
    }

    public function test_a_material_with_no_usable_purchase_is_a_gap_and_never_falls_back_to_its_quote(): void
    {
        $formula = $this->costedProduct(Tenant::factory()->create()->id);
        $version = $formula->versions()->firstOrFail();
        $this->purchase($this->materialA, '100', '8.00');

        $bought = app(CostReportService::class)->report($formula, $version, PriceBasis::Purchases);

        $this->assertFalse($bought['ok']);
        $this->assertNull($bought['total']);
        $this->assertSame([$this->materialB->id], array_values(array_unique(array_filter(array_column($bought['missing'], 'material_id')))));
        $this->assertSame(__('purchase_prices.cost_report.no_purchase_price'), $bought['missing'][0]['reason']);
        $this->assertStringContainsString('tab=purchase_prices', $bought['missing'][0]['href']);
    }

    public function test_the_window_cuts_the_purchases_used(): void
    {
        $formula = $this->costedProduct(Tenant::factory()->create()->id);
        $version = $formula->versions()->firstOrFail();
        $this->purchase($this->materialA, '100', '8.00', '2026-10-01');
        $this->purchase($this->materialA, '100', '12.00', '2026-11-10');

        $all = app(CostReportService::class)->report($formula, $version, PriceBasis::Purchases);
        $recent = app(CostReportService::class)->report($formula, $version, PriceBasis::Purchases, '2026-11-01');

        $this->assertSame('10', $all['lines'][0]['quote']['amount'], '2000 / 200 kg');
        $this->assertSame('12', $recent['lines'][0]['quote']['amount']);
    }

    public function test_the_page_renders_on_the_purchases_basis_and_cannot_be_approved_there(): void
    {
        $formula = $this->costedProduct(Tenant::factory()->create()->id);
        $this->purchase($this->materialA, '100', '8.00');

        $this->get(route('formulas.cost-report', ['formula' => $formula->id, 'price_basis' => 'purchases', 'purchase_from' => '2026-11-01', 'purchase_to' => 'garbage']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('report.price_basis', 'purchases')->where('canApprove', false));
    }

    private function purchase(TradeMaterial $material, string $kg, string $unitCost, string $date = '2026-11-10'): void
    {
        $product = $material->sanad_product_uuid === null
            ? SanadProduct::factory()->create(['uom' => 'كجم', 'units' => []])
            : SanadProduct::query()->where('uuid', $material->sanad_product_uuid)->firstOrFail();
        $material->update(['sanad_product_uuid' => $product->uuid]);
        SanadPurchaseLine::factory()->create([
            'tenant_id' => $product->tenant_id, 'sanad_product_uuid' => $product->uuid, 'purchase_date' => $date, 'purchase_status' => 'received',
            'purchase_uom' => 'كجم', 'quantity' => $kg, 'base_quantity' => $kg, 'received_quantity' => $kg, 'unit_cost' => $unitCost, 'discount_amount' => '0.00',
        ]);
    }
}
