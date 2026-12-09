<?php

namespace Tests\Feature\Landed;

use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeMode;
use App\Enums\Landed\ChargeType;
use App\Enums\Landed\PriceBasis;
use App\Models\ExchangeRate;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Source;
use App\Models\TaxRegime;
use App\Models\TradeMaterial;
use App\Services\Costing\CostReportService;
use App\Services\Landed\ShipmentCostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\Concerns\BuildsCostedFormulas;
use Tests\TestCase;

/**
 * G-07 / G-08 through the real engine script: the landed cost of a shipment is the engine's own figure. TEST-FIXTURE numbers, hand-computed:
 * A 1000 kg x 2 USD, B 500 kg x 4 USD, C 500 kg x 6 USD at 50 EGP/USD = 100000 / 100000 / 150000 EGP; freight 4000 EGP by weight
 * (2000 / 1000 / 1000); duty 700 USD by value (10000 / 10000 / 15000 EGP). Delivered: A 112, B 222, C 332 EGP per kg.
 */
class ShipmentLandedCostTest extends TestCase
{
    use BuildsCostedFormulas, RefreshDatabase;

    private Shipment $shipment;

    /** @var array<string, ShipmentLine> */
    private array $lines = [];

    private function shipment(?callable $state = null): Shipment
    {
        $factory = Shipment::factory()->manualRate('USD', '50')->vatDisabled();
        $this->shipment = $factory->create(['shipment_date' => '2026-03-10'] + ($state ? $state() : []));
        foreach ([['A', '1000', '2'], ['B', '500', '4'], ['C', '500', '6']] as $position => [$name, $quantity, $price]) {
            $this->lines[$name] = ShipmentLine::factory()->create([
                'shipment_id' => $this->shipment->id,
                'trade_material_id' => TradeMaterial::factory()->create(['trade_name' => 'Landed '.$name])->id,
                'quantity' => $quantity, 'unit_price' => $price, 'position' => $position,
            ]);
        }
        ShipmentCharge::factory()->create(['shipment_id' => $this->shipment->id, 'type' => ChargeType::Freight, 'amount' => '4000', 'currency' => 'EGP', 'allocation_basis' => AllocationBasis::Weight, 'position' => 0]);
        ShipmentCharge::factory()->create(['shipment_id' => $this->shipment->id, 'type' => ChargeType::Duty, 'amount' => '700', 'currency' => 'USD', 'allocation_basis' => AllocationBasis::Value, 'position' => 1]);

        return $this->shipment;
    }

    /** @return array<string, mixed> */
    private function preview(): array
    {
        return app(ShipmentCostService::class)->preview($this->shipment->fresh());
    }

    /** @return array<string, string|null> Delivered EGP per kg by material name. */
    private function delivered(array $preview): array
    {
        return collect($preview['lines'])->mapWithKeys(fn (array $line): array => [$line['material'] => $line['delivered_unit_cost']['value'] ?? null])->all();
    }

    public function test_the_delivered_unit_cost_of_each_line_is_the_engines_figure_with_each_charge_share(): void
    {
        $this->shipment();

        $preview = $this->preview();

        $this->assertTrue($preview['ok'], json_encode($preview['missing']));
        $this->assertSame(['Landed A' => '112', 'Landed B' => '222', 'Landed C' => '332'], $this->delivered($preview));
        $this->assertSame('350000', $preview['totals']['invoiceValueEgp']);
        $this->assertSame('39000', $preview['totals']['chargesEgp']);
        $this->assertSame('389000', $preview['totals']['deliveredValueEgp']);
        $freight = collect($preview['lines'][0]['shares'])->firstWhere('basis', 'weight');
        $this->assertSame(['2000', 'EGP'], [$freight['amount_egp'], $freight['currency']]);
        $this->assertSame(64, strlen($preview['hashes']['input']));
        $this->assertSame($this->lines['A']->id, $preview['lines'][0]['line_id']);
    }

    public function test_a_shipment_without_lines_has_no_cost_and_the_engine_is_not_asked(): void
    {
        $this->shipment = Shipment::factory()->create();

        $preview = $this->preview();

        $this->assertTrue($preview['empty']);
        $this->assertFalse($preview['ok']);
    }

    public function test_a_foreign_currency_with_no_dated_rate_is_a_gap_and_no_cost_is_shown(): void
    {
        $this->shipment(fn () => ['currency' => 'USD', 'fx_mode' => Shipment::FX_TABLE, 'fx_rate' => null, 'fx_rate_date' => null, 'fx_source_id' => null, 'fx_confidence' => null]);

        $preview = $this->preview();

        $this->assertFalse($preview['ok']);
        $this->assertCount(3, $preview['lines']);
        $this->assertSame([null, null, null], array_column($preview['lines'], 'delivered_unit_cost'));
        $this->assertSame([], array_filter(array_column($preview['lines'], 'delivered_value_egp')), 'no delivered value either, never a zero');
        $this->assertNotSame([], $preview['missing']);
        $this->assertSame(['cost.fx_rate_required'], array_column($preview['missing'], 'reason'));
        $this->assertSame('fx:USD->EGP', $preview['missing'][0]['property']);
    }

    public function test_the_table_rate_is_the_one_dated_on_or_before_the_shipment_date(): void
    {
        $this->shipment(fn () => ['currency' => 'USD', 'fx_mode' => Shipment::FX_TABLE, 'fx_rate' => null, 'fx_rate_date' => null, 'fx_source_id' => null, 'fx_confidence' => null]);
        ExchangeRate::factory()->create(['rate' => '40', 'rate_date' => '2026-03-01']);
        ExchangeRate::factory()->create(['rate' => '50', 'rate_date' => '2026-03-10']);
        ExchangeRate::factory()->create(['rate' => '60', 'rate_date' => '2026-03-20']);

        $this->assertSame(['Landed A' => '112', 'Landed B' => '222', 'Landed C' => '332'], $this->delivered($this->preview()), 'the 10 March rate is used, not the later one');
    }

    public function test_a_rate_dated_only_after_the_shipment_is_a_gap_never_used(): void
    {
        $this->shipment(fn () => ['currency' => 'USD', 'fx_mode' => Shipment::FX_TABLE, 'fx_rate' => null, 'fx_rate_date' => null, 'fx_source_id' => null, 'fx_confidence' => null]);
        ExchangeRate::factory()->create(['rate' => '60', 'rate_date' => '2026-03-20']);

        $preview = $this->preview();

        $this->assertFalse($preview['ok']);
    }

    public function test_input_vat_that_is_not_recoverable_is_part_of_the_cost_and_a_recoverable_one_is_not(): void
    {
        TaxRegime::factory()->create(['rate_pct' => '14', 'valid_from' => '2026-01-01', 'verification' => 'verified']);
        $this->shipment(fn () => ['vat_mode' => 'rate', 'vat_rate_pct' => '14', 'vat_recoverable' => false]);
        $this->shipment->charges()->where('type', ChargeType::Duty->value)->update(['vat_base' => true]);

        $this->assertSame(['Landed A' => '127.4', 'Landed B' => '252.8', 'Landed C' => '378.2'], $this->delivered($this->preview()), 'VAT on goods + duty (not freight) joins the cost');

        $this->shipment->update(['vat_recoverable' => true]);
        $this->assertSame(['Landed A' => '112', 'Landed B' => '222', 'Landed C' => '332'], $this->delivered($this->preview()));
    }

    public function test_undecided_recoverability_is_a_gap_by_default_and_a_pending_regime_is_flagged(): void
    {
        TaxRegime::factory()->create(['rate_pct' => '14', 'valid_from' => '2026-01-01', 'verification' => 'pending']);
        $this->shipment(fn () => ['vat_mode' => 'rate', 'vat_rate_pct' => '14', 'vat_recoverable' => null]);

        $this->assertNull(config('tax.input_vat.default_recoverable'), 'shipped undecided: nobody assumed it');
        $undecided = $this->preview();
        $this->assertFalse($undecided['ok']);
        $this->assertStringContainsString('input_vat_recoverability', json_encode($undecided['missing']).json_encode(array_column($undecided['missing'], 'reason')));

        $this->shipment->update(['vat_recoverable' => true]);
        $decided = $this->preview();
        $this->assertTrue($decided['ok'], json_encode($decided['missing']));
        $this->assertContains('tax.input_vat_regime_pending', $decided['warnings']);
    }

    public function test_no_vat_choice_at_all_is_a_gap_not_zero_vat(): void
    {
        $this->shipment(fn () => ['vat_mode' => null, 'vat_rate_pct' => null]);

        $this->assertFalse($this->preview()['ok']);
    }

    public function test_a_duty_from_the_line_rates_needs_each_rate_and_never_invents_one(): void
    {
        $this->shipment();
        $this->shipment->charges()->where('type', ChargeType::Duty->value)->update(['mode' => ChargeMode::LineRates->value, 'amount' => null, 'currency' => 'EGP']);
        $source = Source::factory()->create();
        $this->lines['A']->update(['duty_rate_pct' => '5', 'duty_source_id' => $source->id, 'duty_confidence' => 'L3_standard']);

        $preview = $this->preview();

        $this->assertFalse($preview['ok'], 'lines B and C have no duty rate');
        $this->assertStringContainsString('duty_rate', json_encode(array_column($preview['missing'], 'reason')).json_encode($preview['missing']));
    }

    public function test_the_cost_report_keeps_the_stored_quotes_unless_the_delivered_basis_is_chosen(): void
    {
        $formula = $this->costedProduct($this->ownTenant()->id);
        $version = $formula->versions()->firstOrFail();
        $this->deliveredShipment($this->materialA, '10', '100', 'DEL-A');
        $this->deliveredShipment($this->materialB, '25', '100', 'DEL-B');

        $default = app(CostReportService::class)->report($formula, $version);
        $this->assertSame('16', $default['total']['value']);
        $this->assertSame('quote', $default['price_basis']);

        $delivered = app(CostReportService::class)->report($formula, $version, PriceBasis::Delivered);
        $this->assertSame('delivered', $delivered['price_basis']);
        $this->assertSame('17', $delivered['total']['value'], '0.6 x 11 + 0.4 x 26');
        $this->assertSame(['delivered', 'delivered'], array_column(array_column($delivered['lines'], 'quote'), 'origin'));
        $this->assertSame('DEL-A', $delivered['lines'][0]['quote']['shipment']['reference']);
    }

    public function test_a_material_with_no_complete_shipment_is_a_gap_on_the_delivered_basis_and_is_never_priced_with_its_quote(): void
    {
        $formula = $this->costedProduct($this->ownTenant()->id);
        $version = $formula->versions()->firstOrFail();
        $this->deliveredShipment($this->materialA, '10', '100', 'DEL-A');

        $delivered = app(CostReportService::class)->report($formula, $version, PriceBasis::Delivered);

        $this->assertFalse($delivered['ok']);
        $this->assertNull($delivered['total']);
        $this->assertSame('Material B', $delivered['missing'][0]['material']);
        $this->assertSame(__('landed.cost_report.no_delivered_cost'), $delivered['missing'][0]['reason']);
    }

    public function test_an_incomplete_shipment_offers_no_delivered_cost(): void
    {
        $formula = $this->costedProduct($this->ownTenant()->id);
        $version = $formula->versions()->firstOrFail();
        $incomplete = $this->deliveredShipment($this->materialA, '10', '100', 'DEL-A');
        $incomplete->update(['vat_mode' => null]);
        $this->deliveredShipment($this->materialB, '25', '100', 'DEL-B');

        $delivered = app(CostReportService::class)->report($formula, $version, PriceBasis::Delivered);

        $this->assertFalse($delivered['ok']);
        $this->assertSame('Material A', $delivered['missing'][0]['material']);
    }

    public function test_several_shipments_are_costed_in_one_engine_process_with_the_same_figures_as_one_by_one(): void
    {
        $first = $this->deliveredShipment(TradeMaterial::factory()->create(['trade_name' => 'Batch A']), '10', '100', 'BATCH-A');
        $second = $this->deliveredShipment(TradeMaterial::factory()->create(['trade_name' => 'Batch B']), '25', '200', 'BATCH-B');
        $service = app(ShipmentCostService::class);

        $reports = $service->reports([$first->fresh(), $second->fresh()]);
        Process::preventStrayProcesses();

        $this->assertSame([(string) $first->id, (string) $second->id], array_keys($reports));
        $this->assertSame('11', $reports[(string) $first->id]['lines'][0]['deliveredUnitCostPerKg']['value']);
        $this->assertSame('27', $reports[(string) $second->id]['lines'][0]['deliveredUnitCostPerKg']['value']);
        $this->assertSame($reports[(string) $first->id], $service->report($first->fresh()), 'an answered shipment is not sent again');
    }

    /** A complete shipment of 100 kg of the material at `price` EGP per kg plus `freight` EGP of freight: delivered = price + freight / 100. */
    private function deliveredShipment(TradeMaterial $material, string $price, string $freight, string $reference): Shipment
    {
        $shipment = Shipment::factory()->vatDisabled()->create(['reference' => $reference, 'currency' => 'EGP', 'shipment_date' => '2026-11-05']);
        ShipmentLine::factory()->create(['shipment_id' => $shipment->id, 'trade_material_id' => $material->id, 'quantity' => '100', 'unit' => 'kg', 'unit_price' => $price]);
        ShipmentCharge::factory()->create(['shipment_id' => $shipment->id, 'amount' => $freight, 'currency' => 'EGP']);

        return $shipment;
    }
}
