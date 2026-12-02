<?php

namespace Tests\Feature\Production;

use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Enums\Production\ProductionOrderStatus;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Exceptions\Domain\ProductionException;
use App\Models\FormulaCostApproval;
use App\Models\Price;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchCostSnapshot;
use App\Models\ProductionBatchLine;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Source;
use App\Models\TradeMaterial;
use App\Models\User;
use App\Services\Production\BatchActualCostService;
use App\Services\Production\ProductionBatchService;
use App\Services\Production\ProductionOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsProductionFixtures;
use Tests\TestCase;

/**
 * Q-06: the actual cost of a batch at actual purchase prices against the calculated one, through the real engine. TEST-FIXTURE numbers, hand-computed.
 * Batch of 2.5 kg started on 2026-11-25 (window of 180 days: from 2026-05-29): lines Water 2162 g, Surfactant X 300 g, Salt 38 g weighed.
 *   Surfactant: purchases 100 kg @ 80 (15 Oct) + 100 kg @ 90 (10 Nov) = 17000 / 200 kg = 85 EGP/kg      -> 0.3 kg x 85 = 25.5
 *   Salt:       a complete shipment of 100 kg @ 10 + freight 200 EGP by weight = 12 EGP/kg delivered     -> 0.038 kg x 12 = 0.456
 *   Water:      100 kg bought @ 2 = 2 EGP/kg                                                              -> 2.162 kg x 2 = 4.324
 *   materials 30.28 + conversion 10 = 40.28 for 500 units. The approved cost: 0.08 per unit x 500 = 40 (surfactant 80, salt 10, water 2 per kg).
 *   variance 0.28 = +0.7 %. Surfactant line: 25.5 - 0.3 x 80 = +1.5 = +6.25 % (all rate); Salt: 0.456 - 0.0375 x 10 = +0.081 = 0.076 rate + 0.005 quantity.
 */
class BatchActualCostTest extends TestCase
{
    use BuildsProductionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 10:00:00');
        config(['production.cost_variance_threshold_pct' => null, 'production.allow_quote_fallback' => false, 'production.cost_lookback_days' => 180]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A batch whose three lines are weighed at the sheet's weights, with the results typed; closed only when asked. */
    private function batch(bool $close = true, ?string $conversion = '10', bool $approve = true, bool $prices = false): ProductionBatch
    {
        $version = $this->productionProduct(approveCost: false);
        if ($approve) {
            FormulaCostApproval::factory()->create([
                'formula_id' => $this->formula->id, 'formula_version_id' => $version->id, 'unit_cost' => '0.08', 'approved_at' => '2026-11-24 09:00:00',
                'material_prices' => [
                    $this->surfactant->id => ['egp_per_kg' => '80', 'quote_id' => 'q1', 'confidence' => 'L2_supplier_tds'],
                    $this->salt->id => ['egp_per_kg' => '10', 'quote_id' => 'q2', 'confidence' => 'L2_supplier_tds'],
                    $this->water->id => ['egp_per_kg' => '2', 'quote_id' => 'q3', 'confidence' => 'L2_supplier_tds'],
                ],
            ]);
        }
        $order = app(ProductionOrderService::class)->create($version, $this->orderData());
        $order->forceFill(['status' => ProductionOrderStatus::Approved, 'approved_at' => now()])->save();
        $service = app(ProductionBatchService::class);
        $batch = $service->start($order, 'Operator A', null);
        foreach (['Water' => '2162', 'Surfactant X' => '300', 'Salt' => '38'] as $name => $grams) {
            $line = $batch->lines()->get()->first(fn (ProductionBatchLine $row): bool => $row->tradeMaterial->trade_name === $name);
            $service->weigh($batch, $line, ['actual_quantity' => $grams, 'weighed_by' => 'Operator A']);
        }
        $service->results($batch, ['actual_units' => '500', 'actual_conversion_egp' => $conversion]);

        if ($prices) {
            $this->fillPrices();
        }

        return $close ? $service->complete($batch->fresh())->refresh() : $batch->refresh();
    }

    private function bought(TradeMaterial $material, string $kg, string $unitCost, string $date): void
    {
        $product = SanadProduct::query()->where('uuid', $material->sanad_product_uuid)->first() ?? SanadProduct::factory()->create(['uuid' => $material->sanad_product_uuid, 'uom' => 'كجم', 'units' => []]);
        SanadPurchaseLine::factory()->create([
            'tenant_id' => $product->tenant_id, 'sanad_product_uuid' => $product->uuid, 'purchase_date' => $date, 'purchase_status' => 'received',
            'purchase_uom' => 'كجم', 'quantity' => $kg, 'base_quantity' => $kg, 'received_quantity' => $kg, 'unit_cost' => $unitCost, 'discount_amount' => '0.00',
        ]);
    }

    private function shipped(TradeMaterial $material, string $date, bool $complete = true): Shipment
    {
        $shipment = Shipment::factory()->vatDisabled()->create(['reference' => 'SH-Q06-'.$date, 'shipment_date' => $date, 'source_id' => Source::factory()->create()->id, 'currency' => $complete ? 'EGP' : 'USD']);
        ShipmentLine::factory()->create(['shipment_id' => $shipment->id, 'trade_material_id' => $material->id, 'quantity' => '100', 'unit' => 'kg', 'unit_price' => '10']);
        ShipmentCharge::factory()->create(['shipment_id' => $shipment->id, 'type' => ChargeType::Freight, 'amount' => '200', 'currency' => 'EGP', 'allocation_basis' => AllocationBasis::Weight]);

        return $shipment;
    }

    private function fillPrices(): void
    {
        $this->bought($this->surfactant, '100', '80', '2026-10-15');
        $this->bought($this->surfactant, '100', '90', '2026-11-10');
        $this->shipped($this->salt, '2026-11-01');
        $this->bought($this->water, '100', '2', '2026-11-05');
    }

    /** @return array<string, array<string, mixed>> The engine's lines by material name. */
    private function linesByName(array $report): array
    {
        return collect($report['lines'])->mapWithKeys(fn (array $line): array => [explode(' · ', $line['label'])[1] => $line])->all();
    }

    public function test_each_line_is_priced_from_its_own_source_and_the_variance_is_worked_out_exactly(): void
    {
        $batch = $this->batch();
        $this->fillPrices();

        $run = app(BatchActualCostService::class)->compute($batch);
        $report = $run['report'];
        $lines = $this->linesByName($report);

        $this->assertTrue($report['ok']);
        $this->assertSame(['purchases', '85', '25.5'], [$lines['Surfactant X']['source'], $lines['Surfactant X']['unitCost'], $lines['Surfactant X']['cost']['value']]);
        $this->assertSame(['delivered', '12', '0.456', 'SH-Q06-2026-11-01'], [$lines['Salt']['source'], $lines['Salt']['unitCost'], $lines['Salt']['cost']['value'], $lines['Salt']['ref']]);
        $this->assertSame(['purchases', '2', '4.324'], [$lines['Water']['source'], $lines['Water']['unitCost'], $lines['Water']['cost']['value']]);
        $this->assertSame(['30.28', '10', '40.28', '0.08056'], [$report['totals']['materials']['value'], $report['totals']['conversion']['value'], $report['totals']['total']['value'], $report['totals']['perUnit']['value']]);

        $this->assertSame(['40', '0.28', '0.700', 'over', null], [$report['calculated']['total']['value'], $report['variance']['amount']['value'], $report['variance']['pctDisplay'], $report['variance']['direction'], $report['variance']['verdict']]);
        $this->assertSame(['1.5', '6.250', '1.5', '0'], [$lines['Surfactant X']['variance']['amount']['value'], $lines['Surfactant X']['variance']['pctDisplay'], $lines['Surfactant X']['variance']['rateVariance'], $lines['Surfactant X']['variance']['quantityVariance']]);
        $this->assertSame(['0.081', '0.076', '0.005'], [$lines['Salt']['variance']['amount']['value'], $lines['Salt']['variance']['rateVariance'], $lines['Salt']['variance']['quantityVariance']]);
        $this->assertSame('-0.001', $lines['Water']['variance']['amount']['value']);
    }

    public function test_the_window_ends_at_the_batch_date_and_a_shipment_after_it_is_not_used(): void
    {
        $batch = $this->batch();
        $this->fillPrices();
        $this->bought($this->surfactant, '100', '500', '2026-11-30');
        $this->bought($this->surfactant, '100', '1', '2026-01-02');
        $this->shipped($this->salt, '2026-12-01');

        $lines = $this->linesByName(app(BatchActualCostService::class)->compute($batch)['report']);

        $this->assertSame('85', $lines['Surfactant X']['unitCost'], 'A purchase after the batch and one before the 180-day window are both left out.');
        $this->assertSame('SH-Q06-2026-11-01', $lines['Salt']['ref'], 'The newer shipment is dated after the batch.');
    }

    public function test_a_material_with_no_actual_price_is_a_named_gap_and_the_batch_has_no_total(): void
    {
        $batch = $this->batch();
        $this->bought($this->surfactant, '100', '80', '2026-11-10');
        $this->bought($this->water, '100', '2', '2026-11-05');

        app(BatchActualCostService::class)->record($batch, null);
        $answer = app(BatchActualCostService::class)->forPage($batch);
        $report = $answer['report'];

        $this->assertFalse($report['ok']);
        $this->assertNull($report['totals']);
        $this->assertNull($report['variance']);
        $this->assertSame(['line.3.price'], array_column($report['missing'], 'property'));
        $this->assertSame('3 · Salt', $answer['gaps'][0]['materialId']);
        $this->assertSame(__('production.actual_cost.gap_subjects.price'), $answer['gaps'][0]['subject']);
        $salt = $this->linesByName($report)['Salt'];
        $this->assertNull($salt['cost']);
        $this->assertSame(['delivered', 'purchases'], array_column($salt['skipped'], 'source'));
    }

    public function test_the_stored_quote_prices_a_line_only_when_the_owner_enabled_it_and_it_is_flagged(): void
    {
        $batch = $this->batch();
        $this->bought($this->surfactant, '100', '80', '2026-11-10');
        $this->bought($this->water, '100', '2', '2026-11-05');
        Price::factory()->create(['trade_material_id' => $this->salt->id, 'amount' => '15', 'per_unit' => 'kg', 'currency' => 'EGP', 'quoted_on' => '2026-06-01', 'confidence' => 'L2_supplier_tds']);

        $off = $this->linesByName(app(BatchActualCostService::class)->compute($batch)['report'])['Salt'];
        $this->assertNull($off['source'], 'With the fallback off the quote is not used.');

        config(['production.allow_quote_fallback' => true]);
        $run = app(BatchActualCostService::class)->compute($batch);
        $on = $this->linesByName($run['report'])['Salt'];
        $this->assertSame(['quote', true, '15', '0.57'], [$on['source'], $on['fallback'], $on['unitCost'], $on['cost']['value']]);
        $this->assertTrue($run['report']['ok']);
        $this->assertTrue($run['report']['allowQuoteFallback']);
        // A line with a real purchase price is never replaced by the quote, even with the fallback on.
        $this->assertSame('purchases', $this->linesByName($run['report'])['Surfactant X']['source']);
    }

    public function test_a_missing_conversion_stops_the_total_and_is_named(): void
    {
        $batch = $this->batch(close: false, conversion: null);
        $this->fillPrices();

        $report = app(BatchActualCostService::class)->compute($batch)['report'];

        $this->assertFalse($report['ok']);
        $this->assertSame(['conversion'], array_column($report['missing'], 'property'));
        $this->assertNull($report['totals']);
    }

    public function test_the_variance_has_no_verdict_until_the_owner_sets_a_threshold_and_then_follows_it(): void
    {
        $batch = $this->batch();
        $this->fillPrices();

        $this->assertNull(app(BatchActualCostService::class)->compute($batch)['report']['variance']['verdict']);
        config(['production.cost_variance_threshold_pct' => '0.5']);
        $this->assertSame('exceeds', app(BatchActualCostService::class)->compute($batch)['report']['variance']['verdict']);
        config(['production.cost_variance_threshold_pct' => '1']);
        $this->assertSame('within', app(BatchActualCostService::class)->compute($batch)['report']['variance']['verdict']);
    }

    public function test_a_batch_with_no_cost_approval_in_force_has_the_actual_cost_and_no_comparison(): void
    {
        $batch = $this->batch(approve: false);
        $this->fillPrices();

        $report = app(BatchActualCostService::class)->compute($batch)['report'];

        $this->assertTrue($report['ok']);
        $this->assertSame('40.28', $report['totals']['total']['value']);
        $this->assertNull($report['variance']);
        $this->assertSame('production.batch_no_calculated_cost', $report['varianceReason']);
    }

    public function test_closing_the_batch_records_the_cost_and_a_rerun_on_the_same_prices_adds_nothing(): void
    {
        $batch = $this->batch(close: false);
        $this->fillPrices();
        app(ProductionBatchService::class)->complete($batch);

        $snapshot = ProductionBatchCostSnapshot::query()->where('production_batch_id', $batch->id)->sole();
        $this->assertFalse($snapshot->has_gaps);
        $this->assertSame(['40.28', '0.08056', '0.08', '0.28', '0.700', 'over'], [$snapshot->total_cost, $snapshot->per_unit_cost, $snapshot->calculated_unit_cost, $snapshot->variance_amount, $snapshot->variance_pct, $snapshot->variance_direction->value]);
        $this->assertSame([64, 64], [strlen($snapshot->input_hash), strlen($snapshot->output_hash)]);
        $this->assertSame('purchases', collect($snapshot->report['lines'])->firstWhere('id', '2')['source']);
        $this->assertNotEmpty($snapshot->input['lines'], 'The exact input is kept, so the figure can be reproduced.');
        $this->assertSame('2026-11-25', $snapshot->production_date->toDateString());
        $this->assertSame('2026-05-29', $snapshot->window_from->toDateString());

        $same = app(BatchActualCostService::class)->record($batch->refresh(), null);
        $this->assertSame($snapshot->id, $same->id);
        $this->assertSame(1, ProductionBatchCostSnapshot::query()->count());
    }

    public function test_new_purchases_make_a_new_record_and_the_old_one_stays(): void
    {
        $batch = $this->batch(close: false);
        $this->fillPrices();
        app(ProductionBatchService::class)->complete($batch);
        $this->bought($this->surfactant, '100', '110', '2026-11-20');

        $second = app(BatchActualCostService::class)->record($batch->refresh(), null);

        $this->assertSame(2, ProductionBatchCostSnapshot::query()->count());
        // (17000 + 11000) / 300 kg = 93.3333...; 0.3 kg of it
        $this->assertSame('93.33333333333333333333333333333333', collect($second->report['lines'])->firstWhere('id', '2')['unitCost']);
        $this->assertSame(1, ProductionBatchCostSnapshot::query()->where('output_hash', '!=', $second->output_hash)->count());
    }

    public function test_a_closing_with_gaps_records_the_gaps_and_no_figure(): void
    {
        $batch = $this->batch(close: false);
        app(ProductionBatchService::class)->complete($batch);

        $snapshot = ProductionBatchCostSnapshot::query()->where('production_batch_id', $batch->id)->sole();
        $this->assertTrue($snapshot->has_gaps);
        $this->assertNull($snapshot->total_cost);
        $this->assertNull($snapshot->variance_amount);
        $this->assertCount(3, $snapshot->report['missing']);
    }

    public function test_an_open_batch_cannot_be_recorded(): void
    {
        $batch = $this->batch(close: false);

        $this->expectException(ProductionException::class);
        app(BatchActualCostService::class)->record($batch, null);
    }

    public function test_a_recorded_snapshot_cannot_be_changed_or_deleted(): void
    {
        $batch = $this->batch(prices: true);
        $snapshot = ProductionBatchCostSnapshot::query()->where('production_batch_id', $batch->id)->sole();

        $this->assertThrowsException(ImmutableRecordException::class, fn () => $snapshot->update(['total_cost' => '1']));
        $this->assertThrowsException(ImmutableRecordException::class, fn () => $snapshot->delete());
        $this->assertDatabaseRefuses(fn () => \DB::table('production_batch_cost_snapshots')->where('id', $snapshot->id)->update(['total_cost' => '1']));
        $this->assertDatabaseRefuses(fn () => \DB::table('production_batch_cost_snapshots')->where('id', $snapshot->id)->delete());
        $this->assertDatabaseRefuses(fn () => \DB::statement('truncate production_batch_cost_snapshots'));
        // a run with gaps cannot carry a total (the table says so)
        $this->assertDatabaseRefuses(fn () => ProductionBatchCostSnapshot::factory()->create(['production_batch_id' => $batch->id, 'has_gaps' => true]));
    }

    public function test_the_batch_page_shows_the_section_to_a_cost_role_and_never_sends_it_to_the_operator(): void
    {
        $batch = $this->batch(prices: true);

        $owner = $this->pageProps($this->actingAs(User::factory()->create(['role' => 'owner']))->get(route('production.batches.show', $batch))->assertOk());
        $this->assertSame('recorded', $owner['actual_cost']['mode']);
        $this->assertSame('40.28', $owner['actual_cost']['report']['totals']['total']['value']);
        $this->assertCount(1, $owner['actual_cost']['history']);

        $accountant = $this->pageProps($this->actingAs(User::factory()->create(['role' => 'accountant']))->get(route('production.batches.show', $batch))->assertOk());
        $this->assertSame('2026-11-10', $this->linesByName($accountant['actual_cost']['report'])['Surfactant X']['pricedOn'], 'The accountant sees the cost group, and the purchase date is not stripped as a sell price.');

        $operator = $this->actingAs(User::factory()->create(['role' => 'production']))->get(route('production.batches.show', $batch))->assertOk();
        $body = json_encode($this->pageProps($operator));
        $this->assertArrayNotHasKey('actual_cost', $this->pageProps($operator));
        foreach (['40.28', '0.08056', '"purchases"', 'unitCost', 'actual_cost'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $body);
        }
    }

    public function test_the_production_role_is_refused_the_variance_list_and_the_record_action(): void
    {
        $batch = $this->batch(prices: true);
        $operator = User::factory()->create(['role' => 'production']);

        $this->actingAs($operator)->get(route('production.batch-costs.index'))->assertForbidden();
        $this->actingAs($operator)->post(route('production.batches.actual-cost.store', $batch))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'owner']))->get(route('production.batch-costs.index'))->assertOk();
    }

    public function test_the_record_action_appends_when_prices_changed_and_flashes(): void
    {
        $batch = $this->batch(prices: true);
        $this->bought($this->surfactant, '100', '110', '2026-11-20');

        $this->actingAs(User::factory()->create(['role' => 'accountant']))->post(route('production.batches.actual-cost.store', $batch))->assertRedirect()->assertSessionHas('success', __('production.actual_cost.recorded'));

        $this->assertSame(2, ProductionBatchCostSnapshot::query()->count());
    }

    public function test_the_variance_list_filters_by_product_date_direction_and_gaps_and_keeps_a_batch_with_no_record_without_a_figure(): void
    {
        $batch = $this->batch(prices: true);
        $owner = User::factory()->create(['role' => 'owner']);
        $rows = fn (array $query = []): array => $this->pageProps($this->actingAs($owner)->get(route('production.batch-costs.index', $query))->assertOk())['list']['rows'];

        $row = $rows()[0];
        $this->assertSame([$batch->batch_number, '40.28', '0.28', '0.700', 'over', true], [$row['batch_number'], $row['total_cost'], $row['variance_amount'], $row['variance_pct'], $row['variance_direction'], $row['complete']]);
        $this->assertCount(1, $rows(['formula_id' => $this->formula->id]));
        $this->assertCount(0, $rows(['formula_id' => (string) Str::uuid()]));
        $this->assertCount(1, $rows(['production_date_from' => '2026-11-25', 'production_date_to' => '2026-11-25']));
        $this->assertCount(0, $rows(['production_date_from' => '2026-11-26']));
        $this->assertCount(1, $rows(['direction' => 'over']));
        $this->assertCount(0, $rows(['direction' => 'under']));
        $this->assertCount(0, $rows(['has_gaps' => '1']));

    }
}
