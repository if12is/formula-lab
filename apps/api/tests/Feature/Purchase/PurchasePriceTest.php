<?php

namespace Tests\Feature\Purchase;

use App\Enums\SourceKind;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Purchase\PurchasePriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * G-06: the weighted-average actual purchase price of a material, from the Sanad purchase mirror, by the engine. The figures are the
 * hand-computed ones of the engine tests: 2 drums of 25 kg at 1287.50 + 100 kg at 56.00 = 8175 EGP for 150 kg = 54.5 EGP/kg.
 */
class PurchasePriceTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCT = '11111111-1111-4111-8111-111111111111';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
    }

    private function product(array $attributes = []): SanadProduct
    {
        return SanadProduct::factory()->create($attributes + [
            'uuid' => self::PRODUCT, 'tenant_id' => $this->tenant->id, 'uom' => 'كجم',
            'units' => [['uuid' => (string) Str::uuid(), 'uom_name' => 'جركن 25 كجم', 'conversion_factor' => '25.000000', 'is_purchase_default' => true]],
        ]);
    }

    private function material(?string $product = self::PRODUCT): TradeMaterial
    {
        return TradeMaterial::factory()->create(['tenant_id' => $this->tenant->id, 'sanad_product_uuid' => $product]);
    }

    private function line(array $attributes = []): SanadPurchaseLine
    {
        return SanadPurchaseLine::factory()->create($attributes + ['tenant_id' => $this->tenant->id, 'sanad_product_uuid' => self::PRODUCT]);
    }

    private function drums(): SanadPurchaseLine
    {
        return $this->line(['purchase_date' => '2026-10-05', 'purchase_uom' => 'جركن 25 كجم', 'quantity' => '2.00', 'received_quantity' => '2.00', 'base_quantity' => '50.00', 'unit_cost' => '1287.50']);
    }

    private function loose(array $attributes = []): SanadPurchaseLine
    {
        return $this->line($attributes + ['purchase_date' => '2026-11-10', 'purchase_uom' => 'كجم', 'quantity' => '100.00', 'received_quantity' => '100.00', 'base_quantity' => '100.00', 'unit_cost' => '56.00']);
    }

    /** @return array<string, mixed> */
    private function report(TradeMaterial $material, ?string $from = null, ?string $to = null): array
    {
        return app(PurchasePriceService::class)->reports(collect([$material]), $from, $to)[$material->getKey()];
    }

    public function test_mixed_units_are_converted_by_the_declared_factors_and_the_price_is_the_weighted_average(): void
    {
        $this->product();
        $this->drums();
        $this->loose();
        $material = $this->material();

        $report = $this->report($material);

        $this->assertTrue($report['ok']);
        $this->assertSame('54.5', $report['price']['value']);
        $this->assertSame('54.50', $report['displayPrice']);
        $this->assertSame('L2_supplier_tds', $report['price']['confidence']);
        $this->assertSame('2026-11-10', $report['price']['validFrom']);
        $source = Source::query()->findOrFail($report['price']['sourceId']);
        $this->assertSame(SourceKind::SanadPurchases->value, $source->kind);
        $this->assertSame(['150', '8175', '2'], [$report['totals']['kg'], $report['totals']['net'], $report['totals']['linesUsed']]);
        $this->assertSame(['used', 'used'], array_column($report['lines'], 'verdict'));
    }

    public function test_the_window_cuts_lines_and_both_ends_are_inclusive(): void
    {
        $this->product();
        $this->drums();
        $this->loose();
        $material = $this->material();

        $this->assertSame('56', $this->report($material, '2026-11-01')['price']['value']);
        $this->assertSame('51.5', $this->report($material, null, '2026-10-31')['price']['value']);
        $this->assertSame('54.5', $this->report($material, '2026-10-05', '2026-11-10')['price']['value']);
        $this->assertSame('window_invalid', substr($this->report($material, '2026-12-01', '2026-11-01')['missing'][0]['reason'], 9));
    }

    public function test_a_unit_without_a_declared_conversion_is_missing_never_zero(): void
    {
        $this->product();
        $this->loose();
        $this->line(['purchase_uom' => 'كرتونة', 'quantity' => '4.00', 'unit_cost' => '300.00']);

        $report = $this->report($this->material());

        $this->assertFalse($report['ok']);
        $this->assertNull($report['price']);
        $this->assertSame('purchase.conversion_missing', $report['missing'][0]['reason']);
    }

    public function test_cancelled_returned_and_unreceived_purchases_are_excluded_and_say_why(): void
    {
        $this->product();
        $this->loose();
        $this->loose(['sanad_uuid' => (string) Str::uuid(), 'purchase_status' => 'cancelled', 'unit_cost' => '1.00']);
        $this->loose(['sanad_uuid' => (string) Str::uuid(), 'purchase_status' => 'returned', 'unit_cost' => '1.00']);

        $report = $this->report($this->material());

        $this->assertSame('56', $report['price']['value']);
        $this->assertEqualsCanonicalizing([null, 'purchase.excluded_cancelled', 'purchase.excluded_returned'], array_column($report['lines'], 'reason'));
    }

    public function test_a_short_receipt_lowers_the_confidence_and_a_foreign_currency_line_is_missing(): void
    {
        $this->product();
        $this->loose(['received_quantity' => '90.00']);
        $material = $this->material();

        $this->assertSame('L3_standard', $this->report($material)['price']['confidence']);

        $this->line(['currency' => 'USD', 'purchase_uom' => 'كجم', 'quantity' => '1.00', 'unit_cost' => '2.00']);
        $this->assertSame('purchase.currency_not_egp', $this->report($material)['missing'][0]['reason']);
    }

    public function test_a_material_with_no_sanad_product_or_no_purchases_is_a_named_gap(): void
    {
        $this->product();

        $this->assertSame('purchase.not_linked', $this->report($this->material(null))['missing'][0]['reason']);
        $this->assertSame('purchase.no_purchases', $this->report($this->material())['missing'][0]['reason']);
    }

    public function test_a_base_unit_that_is_not_a_known_weight_cannot_be_converted(): void
    {
        $this->product(['uom' => 'لتر', 'units' => []]);
        $this->line(['purchase_uom' => 'لتر', 'quantity' => '10.00', 'unit_cost' => '5.00']);

        $this->assertSame('purchase.base_unit_not_mass', $this->report($this->material())['missing'][0]['reason']);
    }

    public function test_several_materials_are_priced_in_one_engine_run_and_do_not_mix_lines(): void
    {
        $this->product();
        $other = '22222222-2222-4222-8222-222222222222';
        SanadProduct::factory()->create(['uuid' => $other, 'tenant_id' => $this->tenant->id, 'uom' => 'kg', 'units' => []]);
        $this->loose();
        $this->line(['sanad_product_uuid' => $other, 'purchase_uom' => 'kg', 'quantity' => '10.00', 'unit_cost' => '20.00']);
        $a = $this->material();
        $b = $this->material($other);

        $reports = app(PurchasePriceService::class)->reports(collect([$a, $b]));

        $this->assertSame('56', $reports[$a->getKey()]['price']['value']);
        $this->assertSame('20', $reports[$b->getKey()]['price']['value']);
    }
}
