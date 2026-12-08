<?php

namespace Tests\Feature\Costing;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Landed\PriceBasis;
use App\Exceptions\Domain\PriceBasisConfigException;
use App\Models\Formula;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Models\User;
use App\Services\Costing\CostApprovalService;
use App\Services\Landed\DeliveredCoverageService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\Concerns\BuildsCostedFormulas;
use Tests\TestCase;

/**
 * F-13 follow-up: ONE configurable default price basis (config costing.default_price_basis, env COSTING_DEFAULT_PRICE_BASIS) read by the cost report;
 * approval stays on the stored quotes whatever it says; and the coverage indicator (the share of the materials used in the approved formulas that have
 * a complete delivered cost, by the engine). TEST-FIXTURE numbers, hand-computed: A 60 % at 10 EGP/kg and B 40 % at 25 (quotes) = 6 + 10 = 16;
 * a complete shipment of 100 kg + 100 EGP freight puts delivered = price + 1: A 11, B 26 => 0.6 x 11 + 0.4 x 26 = 6.6 + 10.4 = 17.
 */
class DefaultPriceBasisTest extends TestCase
{
    use BuildsCostedFormulas, RefreshDatabase;

    private function tenantId(): string
    {
        return (string) app(EnsureDefaultTenantAction::class)()->getKey();
    }

    /** A complete shipment of 100 kg at `price` EGP/kg + `freight` EGP freight (delivered = price + freight / 100). */
    private function shipment(TradeMaterial $material, string $price, string $freight = '100'): Shipment
    {
        $shipment = Shipment::factory()->vatDisabled()->create(['currency' => 'EGP', 'shipment_date' => '2026-11-05']);
        ShipmentLine::factory()->create(['shipment_id' => $shipment->id, 'trade_material_id' => $material->id, 'quantity' => '100', 'unit' => 'kg', 'unit_price' => $price]);
        ShipmentCharge::factory()->create(['shipment_id' => $shipment->id, 'amount' => $freight, 'currency' => 'EGP']);

        return $shipment;
    }

    public function test_the_shipped_default_is_the_stored_quotes(): void
    {
        $this->assertSame('quote', config('costing.default_price_basis'));
        $this->assertSame(PriceBasis::Quote, PriceBasis::configured());
        $this->assertNull(config('landed.default_price_basis'), 'the setting lives in one place only');
    }

    public function test_each_allowed_value_is_accepted(): void
    {
        foreach (PriceBasis::cases() as $case) {
            config(['costing.default_price_basis' => $case->value]);
            $this->assertSame($case, PriceBasis::configured());
        }
    }

    public function test_an_invalid_value_is_refused_with_a_translated_message_never_a_fallback(): void
    {
        config(['costing.default_price_basis' => 'cheapest']);

        foreach (['ar', 'en'] as $locale) {
            App::setLocale($locale);
            try {
                PriceBasis::configured();
                $this->fail('an unknown basis must not fall back to another');
            } catch (PriceBasisConfigException $exception) {
                $this->assertStringContainsString('cheapest', $exception->getMessage());
                $this->assertStringContainsString('quote, delivered, purchases', $exception->getMessage());
                $this->assertStringContainsString('COSTING_DEFAULT_PRICE_BASIS', $exception->getMessage());
                $this->assertNotSame('landed.exceptions.invalid_default_price_basis', $exception->getMessage(), 'the key is translated');
            }
        }
        config(['costing.default_price_basis' => null]);
        $this->expectException(PriceBasisConfigException::class);
        PriceBasis::configured();
    }

    public function test_the_cost_report_uses_the_configured_default_and_an_explicit_choice_wins(): void
    {
        $formula = $this->costedProduct($this->tenantId());
        $this->shipment($this->materialA, '10');
        $this->shipment($this->materialB, '25');
        $url = route('formulas.cost-report', $formula);

        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('report.price_basis', 'quote')->where('report.total.value', '16'));

        config(['costing.default_price_basis' => 'delivered']);
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('report.price_basis', 'delivered')->where('report.total.value', '17')->where('canApprove', false));
        $this->get($url.'?price_basis=quote')->assertOk()->assertInertia(fn ($page) => $page->where('report.price_basis', 'quote')->where('report.total.value', '16'));
    }

    public function test_on_a_delivered_default_a_material_without_a_delivered_cost_is_a_gap_never_its_quote(): void
    {
        $formula = $this->costedProduct($this->tenantId());
        $this->shipment($this->materialA, '10');
        config(['costing.default_price_basis' => 'delivered']);

        $this->get(route('formulas.cost-report', $formula))->assertOk()->assertInertia(fn ($page) => $page
            ->where('report.price_basis', 'delivered')
            ->where('report.total', null)
            ->where('report.missing.0.material', 'Material B'));
    }

    public function test_approval_stays_on_the_stored_quotes_whatever_the_default_says(): void
    {
        $formula = $this->costedProduct($this->tenantId());
        config(['costing.default_price_basis' => 'delivered']);

        // No shipment exists for either material: on the delivered basis the cost would be a gap, yet the approval is made on the quotes (16).
        $approval = app(CostApprovalService::class)->approve($formula, User::factory()->create(), 'default basis is delivered');

        $this->assertSame($formula->versions()->firstOrFail()->id, $approval->formula_version_id);
    }

    // ---- coverage ---------------------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function coverage(): array
    {
        return app(DeliveredCoverageService::class)->report();
    }

    /** @return array{0: TradeMaterial, 1: TradeMaterial, 2: TradeMaterial} A, B, C. */
    private function approvedWorld(): array
    {
        $a = TradeMaterial::factory()->create(['trade_name' => 'Cover A']);
        $b = TradeMaterial::factory()->create(['trade_name' => 'Cover B']);
        $c = TradeMaterial::factory()->create(['trade_name' => 'Cover C']);
        $one = Formula::factory()->create(['tenant_id' => $this->tenantId(), 'code' => 'COV-1']);
        $two = Formula::factory()->create(['tenant_id' => $this->tenantId(), 'code' => 'COV-2']);
        $this->version($one, 1, [[$a, '60'], [$b, '40']]);
        $this->version($two, 1, [[$b, '50'], [$c, '50']]);

        return [$a, $b, $c];
    }

    public function test_coverage_counts_each_used_material_once_and_the_engine_gives_the_percentage(): void
    {
        [$a, $b, $c] = $this->approvedWorld();
        // A complete shipment for A only. B is on an incomplete shipment (no VAT decision), C on none.
        $this->shipment($a, '10');
        $this->shipment($b, '25')->update(['vat_mode' => null]);

        $report = $this->coverage();

        // Used {A, B, C} = 3 (B is in two formulas, counted once); covered {A} = 1 => 1 / 3 = 33.333 %.
        $this->assertSame(['3', '1', '33.333', 2, 2], [$report['used'], $report['covered'], $report['percent'], $report['uncovered_count'], $report['formulas_count']]);
        $this->assertEqualsCanonicalizing(['Cover B', 'Cover C'], array_column($report['uncovered'], 'name'));
        $this->assertSame('quote', $report['default_basis']);

        $this->shipment($b, '25');
        $this->assertSame(['3', '2', '66.667'], [$this->coverage()['used'], $this->coverage()['covered'], $this->coverage()['percent']]);

        $this->shipment($c, '40');
        $full = $this->coverage();
        $this->assertSame(['3', '3', '100.000', 0, []], [$full['used'], $full['covered'], $full['percent'], $full['uncovered_count'], $full['uncovered']]);
    }

    public function test_the_owner_threshold_of_80_percent_is_reported_by_the_engine_and_never_switches_the_basis_itself(): void
    {
        $this->assertSame('80', (require config_path('costing.php'))['delivered_switch_coverage_percent']);

        [$a, $b, $c] = $this->approvedWorld();
        $this->shipment($a, '10');
        $this->shipment($b, '25');
        // 2 of 3 = 66.667 % (not above 80); all 3 = 100 % (above).
        $two = $this->coverage();
        $this->assertSame(['80', false, 'quote'], [$two['switch_threshold_percent'], $two['switch_threshold_exceeded'], $two['default_basis']]);

        $this->shipment($c, '40');
        $three = $this->coverage();
        $this->assertSame(['80', true], [$three['switch_threshold_percent'], $three['switch_threshold_exceeded']]);
        $this->assertSame('quote', $three['default_basis'], 'the person makes the switch, not the report');
    }

    public function test_only_the_newest_approved_version_of_each_formula_counts_and_drafts_and_other_tenants_do_not(): void
    {
        [$a, $b, $c] = $this->approvedWorld();
        $formula = Formula::query()->where('code', 'COV-1')->firstOrFail();
        // v2 approved drops B: COV-1 now uses A only. A draft version and a formula of another tenant use D and E and do not count.
        $this->version($formula, 2, [[$a, '100']]);
        $draft = Formula::factory()->create(['tenant_id' => $this->tenantId(), 'code' => 'COV-3']);
        $this->version($draft, 1, [[TradeMaterial::factory()->create(['trade_name' => 'Cover D']), '100']], approved: false);
        // Another tenant's data is set up as the install itself (no signed-in tenant), as the signed-in one could not write it.
        app(CurrentTenant::class)->runAs(null, function (): void {
            $other = Formula::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'code' => 'COV-4']);
            $this->version($other, 1, [[TradeMaterial::factory()->create(['trade_name' => 'Cover E']), '100']]);
        });
        $this->shipment($a, '10');

        $report = $this->coverage();

        // COV-1 v2: {A}; COV-2: {B, C} => used 3 (A, B, C), covered 1 (A).
        $this->assertSame(['3', '1', '33.333', 2], [$report['used'], $report['covered'], $report['percent'], $report['formulas_count']]);
        $this->assertEqualsCanonicalizing(['Cover B', 'Cover C'], array_column($report['uncovered'], 'name'));
    }

    public function test_with_no_approved_formula_there_is_no_percentage_not_zero(): void
    {
        $report = $this->coverage();

        $this->assertSame(['0', '0', null, 0], [$report['used'], $report['covered'], $report['percent'], $report['formulas_count']]);
    }

    public function test_the_data_quality_page_shows_coverage_with_the_note_to_a_cost_role_only(): void
    {
        [$a] = $this->approvedWorld();
        $this->shipment($a, '10');
        config(['costing.default_price_basis' => 'delivered']);

        $this->actingAs(User::factory()->create(['role' => 'owner']))->get(route('data-quality.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('coverage.percent', '33.333')
            ->where('coverage.default_basis', 'delivered'));
        $this->actingAs(User::factory()->create(['role' => 'production']))->get(route('data-quality.index'))->assertOk()->assertInertia(fn ($page) => $page->where('coverage', null));
        $this->assertStringContainsString('COSTING_DEFAULT_PRICE_BASIS=delivered', __('data_quality.coverage.note'));
    }
}
