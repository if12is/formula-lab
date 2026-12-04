<?php

namespace Tests\Feature\Landed;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Enums\ProductTier;
use App\Models\Formula;
use App\Models\PerformanceMeasurement;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\TierProfile;
use App\Models\TradeMaterial;
use App\Support\Assistant\AssistantToolRegistry;
use App\Support\Assistant\ToolContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsTierMaterials;
use Tests\TestCase;

/**
 * F-13: the tier optimizer and the assistant's calculate_formula cost materials with the delivered (landed) cost when asked, by the same rule as
 * the cost report (PriceBasisQuoteService), and the default stays the stored quotes. Real engine and optimizer processes. TEST-FIXTURE numbers,
 * hand-computed: one EGP shipment of water 1000 kg x 1 EGP and surfactant 100 kg x 100 EGP with freight 1100 EGP by value:
 * water 1000 + 100 = 1100 / 1000 kg = 1.1 EGP/kg, surfactant 10000 + 1000 = 11000 / 100 kg = 110 EGP/kg.
 * Active matter >= 10 % (water 0 %, surfactant 50 %) => 80 % water + 20 % surfactant = 0.88 + 22 = 22.88 EGP/kg (quote basis: 20.8).
 */
class PriceBasisCostingTest extends TestCase
{
    use BuildsTierMaterials, RefreshDatabase;

    private Formula $formula;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tierMaterials();
        $this->formula = Formula::factory()->create(['tenant_id' => app(EnsureDefaultTenantAction::class)()->getKey(), 'product_type' => 'shampoo', 'tier' => ProductTier::Economy]);
        TierProfile::factory()->create([
            'tenant_id' => $this->formula->tenant_id, 'product_type' => 'shampoo', 'tier' => ProductTier::Economy, 'source_id' => $this->source->id,
            'profile' => [
                'targetRetailPrice' => ['per' => 'kg', 'value' => null],
                'constraints' => ['totalActiveMinPct' => '10', 'totalActiveMaxPct' => null, 'maxCostEGPperKg' => null, 'functionBounds' => [], 'requiredMaterials' => [], 'forbiddenMaterials' => [], 'materialBounds' => [], 'measuredRequirements' => []],
            ],
        ]);
    }

    /** @param  list<array{0: TradeMaterial, 1: string, 2: string}>  $lines  Material, kg, EGP invoice price per kg. */
    private function shipment(array $lines, string $freightEgp, string $currency = 'EGP'): Shipment
    {
        $shipment = Shipment::factory()->vatDisabled()->create(['shipment_date' => '2026-11-10', 'currency' => $currency]);
        foreach ($lines as $position => [$material, $kg, $price]) {
            ShipmentLine::factory()->create(['shipment_id' => $shipment->id, 'trade_material_id' => $material->id, 'quantity' => $kg, 'unit_price' => $price, 'position' => $position]);
        }
        ShipmentCharge::factory()->create(['shipment_id' => $shipment->id, 'type' => ChargeType::Freight, 'amount' => $freightEgp, 'currency' => 'EGP', 'allocation_basis' => AllocationBasis::Value, 'position' => 0]);

        return $shipment;
    }

    private function solve(array $extra = []): TestResponse
    {
        return $this->postJson('/tiers/solve', ['formula_id' => $this->formula->id, 'tier' => 'economy', 'qs_material_id' => $this->water->id, ...$extra]);
    }

    public function test_the_default_basis_is_still_the_stored_quotes(): void
    {
        $this->shipment([[$this->water, '1000', '1'], [$this->surfactant, '100', '100']], '1100');

        $answer = $this->solve()->assertOk()->json();

        $this->assertSame('quote', $answer['price_basis']);
        $this->assertSame('20.8', $answer['cost_per_kg']);
    }

    public function test_the_delivered_basis_costs_the_optimizer_with_the_landed_cost_of_the_shipment(): void
    {
        $this->shipment([[$this->water, '1000', '1'], [$this->surfactant, '100', '100']], '1100');

        $answer = $this->solve(['price_basis' => 'delivered'])->assertOk()->json();

        $this->assertSame('delivered', $answer['price_basis']);
        $this->assertSame('optimal', $answer['status']);
        $this->assertSame('22.88', $answer['cost_per_kg']);
        $this->assertSame([['Water', '1.1'], ['Surfactant', '110']], array_map(fn (array $line): array => [$line['material'], $line['priceEGPperKg']], $answer['formula']));
    }

    public function test_a_material_with_no_shipment_is_left_out_and_named_never_priced_from_its_quote(): void
    {
        $this->shipment([[$this->surfactant, '100', '100']], '1100');

        $answer = $this->postJson('/tiers/solve', ['formula_id' => $this->formula->id, 'tier' => 'economy', 'price_basis' => 'delivered'])->assertOk()->json();

        $this->assertContains('Water', array_column($answer['excluded'], 'material'));
        $this->assertSame(['Surfactant'], array_column($answer['formula'], 'material'));
        // Surfactant alone: 100 % x (10000 + 1100) / 100 kg = 111 EGP/kg (all the freight sits on the only line), not the 20.8 of the quote basis.
        $this->assertSame('111', $answer['cost_per_kg']);
    }

    public function test_an_incomplete_shipment_offers_no_price_so_nothing_is_costed_from_it(): void
    {
        // A EUR invoice with no dated rate on file: the engine cannot complete the shipment, so no delivered candidate exists.
        $this->shipment([[$this->water, '1000', '1'], [$this->surfactant, '100', '100']], '1100', 'EUR');

        $answer = $this->solve(['price_basis' => 'delivered'])->assertOk()->json();

        $this->assertNotSame('optimal', $answer['status']);
        $this->assertSame([], $answer['formula']);
        $this->assertEqualsCanonicalizing(['Water', 'Surfactant'], array_column($answer['excluded'], 'material'));
        $this->assertNull($answer['cost_per_kg']);
    }

    public function test_an_unknown_basis_is_refused(): void
    {
        $this->solve(['price_basis' => 'cheapest'])->assertUnprocessable()->assertJsonValidationErrors('price_basis');
    }

    public function test_the_saved_draft_and_its_measurement_carry_the_same_basis(): void
    {
        $this->shipment([[$this->water, '1000', '1'], [$this->surfactant, '100', '100']], '1100');

        $this->postJson('/tiers/versions', ['formula_id' => $this->formula->id, 'tier' => 'economy', 'qs_material_id' => $this->water->id, 'price_basis' => 'delivered'])->assertCreated();

        $version = $this->formula->versions()->reorder()->firstOrFail();
        $this->assertSame('22.88', $version->provenance->cost_per_kg);
        $after = PerformanceMeasurement::query()->where('formula_version_id', $version->id)->get()->first(fn (PerformanceMeasurement $row): bool => $row->kind->value === 'optimizer_cost_after');
        $this->assertSame('delivered', $after->context['basis']);
        $this->assertSame('22.88', rtrim(rtrim((string) $after->value, '0'), '.'));
    }

    public function test_the_tiers_page_offers_the_basis_options_with_the_default_first(): void
    {
        $this->get(route('tiers.index', ['formula' => $this->formula->id]))->assertOk()->assertInertia(fn ($page) => $page
            ->where('defaultPriceBasis', 'quote')
            ->where('priceBasisOptions.0.value', 'quote')
            ->has('priceBasisOptions', 3));
    }

    public function test_a_delivered_default_applies_to_the_optimizer_the_tiers_page_and_the_assistant_and_an_explicit_choice_still_wins(): void
    {
        $this->shipment([[$this->water, '1000', '1'], [$this->surfactant, '100', '100']], '1100');
        config(['costing.default_price_basis' => 'delivered']);
        $lines = [['materialId' => $this->water->id, 'percentWW' => '80'], ['materialId' => $this->surfactant->id, 'percentWW' => '20']];

        $answer = $this->solve()->assertOk()->json();
        $this->assertSame(['delivered', '22.88'], [$answer['price_basis'], $answer['cost_per_kg']]);
        $this->assertSame(['quote', '20.8'], [$this->solve(['price_basis' => 'quote'])->json('price_basis'), $this->solve(['price_basis' => 'quote'])->json('cost_per_kg')]);

        $this->get(route('tiers.index', ['formula' => $this->formula->id]))->assertInertia(fn ($page) => $page->where('defaultPriceBasis', 'delivered'));

        $tool = $this->calculate(['lines' => $lines]);
        $this->assertSame(['delivered', '22.88'], [$tool['data']['priceBasis'], $tool['data']['total']['value']]);
        $this->assertSame('20.8', $this->calculate(['lines' => $lines, 'priceBasis' => 'quote'])['data']['total']['value']);
    }

    /** @return array{ok: bool, data: array<string, mixed>, missing: list<array<string, mixed>>, warnings: list<string>} */
    private function calculate(array $input): array
    {
        return app(AssistantToolRegistry::class)->get('calculate_formula')($input, new ToolContext);
    }

    public function test_calculate_formula_costs_a_what_if_with_the_delivered_cost_only_when_asked(): void
    {
        $this->shipment([[$this->water, '1000', '1'], [$this->surfactant, '100', '100']], '1100');
        $lines = [['materialId' => $this->water->id, 'percentWW' => '80'], ['materialId' => $this->surfactant->id, 'percentWW' => '20']];

        $default = $this->calculate(['lines' => $lines]);
        $this->assertTrue($default['ok']);
        $this->assertSame('quote', $default['data']['priceBasis']);
        $this->assertSame('20.8', $default['data']['total']['value']);

        $delivered = $this->calculate(['lines' => $lines, 'priceBasis' => 'delivered']);
        $this->assertTrue($delivered['ok']);
        $this->assertSame('delivered', $delivered['data']['priceBasis']);
        $this->assertSame('22.88', $delivered['data']['total']['value']);
        $this->assertSame('1.1', $delivered['data']['lines'][0]['priceEgpPerKg']);
    }

    public function test_calculate_formula_reports_a_material_without_landed_cost_as_missing_not_as_its_quote(): void
    {
        $this->shipment([[$this->surfactant, '100', '100']], '1100');
        $lines = [['materialId' => $this->water->id, 'percentWW' => '80'], ['materialId' => $this->surfactant->id, 'percentWW' => '20']];

        $answer = $this->calculate(['lines' => $lines, 'priceBasis' => 'delivered']);

        $this->assertFalse($answer['ok']);
        $this->assertNull($answer['data']['total']);
        $this->assertSame('delivered', $answer['data']['priceBasis']);
        $this->assertSame([$this->water->id], array_values(array_unique(array_column($answer['missing'], 'materialId'))));
    }

    public function test_calculate_formula_advertises_the_basis_and_refuses_an_unknown_one(): void
    {
        $definition = collect(app(AssistantToolRegistry::class)->definitions())->firstWhere('name', 'calculate_formula');
        $this->assertSame(['quote', 'delivered', 'purchases'], $definition['input_schema']['properties']['priceBasis']['enum']);

        $this->expectException(\Throwable::class);
        $this->calculate(['lines' => [['materialId' => $this->water->id, 'percentWW' => '100']], 'priceBasis' => 'cheapest']);
    }
}
