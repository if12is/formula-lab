<?php

namespace Tests\Feature\Landed;

use App\Enums\Coa\CoaExtractionStatus;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Models\CoaExtraction;
use App\Models\CoaExtractionEvent;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * S-11: the Sanad purchases at intake with their landed cost (the engine's figure of the shipment recorded for the purchase) and the certificate
 * of analysis of each lot. TEST-FIXTURE numbers, the same shipment as ShipmentLandedCostTest: A 1000 kg x 2 USD, B 500 kg x 4 USD, C 500 kg x 6 USD
 * at 50 EGP/USD, freight 4000 EGP by weight and duty 700 USD by value => delivered A 112, B 222, C 332 EGP per kg.
 */
class IntakeTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private SanadSupplier $supplier;

    /** @var array<string, TradeMaterial> */
    private array $materials = [];

    /** @var array<string, SanadProduct> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->supplier = SanadSupplier::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Nile Chemicals']);
        foreach (['A', 'B', 'C'] as $name) {
            $this->products[$name] = SanadProduct::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Sanad '.$name]);
            $this->materials[$name] = TradeMaterial::factory()->create(['trade_name' => 'Intake '.$name, 'sanad_product_uuid' => $this->products[$name]->uuid]);
        }
    }

    /** @param  array<string, mixed>  $over */
    private function line(string $purchase, string $product, ?string $lot, array $over = []): SanadPurchaseLine
    {
        return SanadPurchaseLine::factory()->create(array_merge([
            'tenant_id' => $this->tenant->id, 'sanad_purchase_uuid' => $purchase, 'sanad_supplier_uuid' => $this->supplier->uuid,
            'sanad_product_uuid' => $product, 'batch_number' => $lot, 'invoice_number' => 'INV-'.substr($purchase, 0, 4),
        ], $over));
    }

    private function certificate(string $material, ?string $lot, ?CoaExtractionStatus $status, string $createdAt = '2026-11-20 10:00:00'): CoaExtraction
    {
        $extraction = CoaExtraction::factory()->create(['trade_material_id' => $this->materials[$material]->id, 'lot_no' => $lot, 'created_at' => $createdAt]);
        if ($status !== null) {
            CoaExtractionEvent::factory()->create(['coa_extraction_id' => $extraction->id, 'status' => $status]);
        }

        return $extraction;
    }

    private function shipmentFor(string $purchase, bool $complete = true): Shipment
    {
        $shipment = ($complete ? Shipment::factory()->manualRate('USD', '50')->vatDisabled() : Shipment::factory()->vatDisabled()->state(['currency' => 'EUR']))
            ->create(['shipment_date' => '2026-03-10', 'sanad_purchase_uuid' => $purchase, 'reference' => 'SH-'.substr($purchase, 0, 4)]);
        foreach ([['A', '1000', '2'], ['B', '500', '4'], ['C', '500', '6']] as $position => [$name, $kg, $price]) {
            ShipmentLine::factory()->create(['shipment_id' => $shipment->id, 'trade_material_id' => $this->materials[$name]->id, 'quantity' => $kg, 'unit_price' => $price, 'position' => $position]);
        }
        ShipmentCharge::factory()->create(['shipment_id' => $shipment->id, 'type' => ChargeType::Freight, 'amount' => '4000', 'currency' => 'EGP', 'allocation_basis' => AllocationBasis::Weight, 'position' => 0]);
        ShipmentCharge::factory()->create(['shipment_id' => $shipment->id, 'type' => ChargeType::Duty, 'amount' => '700', 'currency' => 'USD', 'allocation_basis' => AllocationBasis::Value, 'position' => 1]);

        return $shipment;
    }

    private const P1 = '11111111-1111-4111-8111-111111111111';

    private const P2 = '22222222-2222-4222-8222-222222222222';

    private const P3 = '33333333-3333-4333-8333-333333333333';

    /** P1 complete shipment + 3 lines, P2 incomplete shipment, P3 no shipment. */
    private function world(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-A');
        $this->line(self::P1, $this->products['B']->uuid, 'lot-b');
        $this->line(self::P1, $this->products['C']->uuid, null);
        $this->shipmentFor(self::P1);
        $this->certificate('A', '  lot-a ', CoaExtractionStatus::Confirmed);
        $this->certificate('B', 'LOT-B', null);

        $this->line(self::P2, $this->products['A']->uuid, 'LOT-X', ['purchase_date' => '2026-11-10', 'purchase_status' => 'draft']);
        $this->shipmentFor(self::P2, false);

        $this->line(self::P3, $this->products['A']->uuid, 'LOT-Z', ['purchase_date' => '2026-11-25', 'sanad_supplier_uuid' => SanadSupplier::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Delta Trading'])->uuid]);
        $this->certificate('A', 'LOT-Z', CoaExtractionStatus::Rejected);
    }

    /** @return array<string, array<string, mixed>> The rows of the list by purchase uuid. */
    private function rows(string $query = ''): array
    {
        $rows = [];
        $this->get(route('shipments.intake.index').$query)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$rows): void {
            $rows = collect($page->toArray()['props']['list']['rows'])->keyBy('purchase_uuid')->all();
        });

        return $rows;
    }

    public function test_the_list_groups_lines_into_purchases_with_the_landed_state_and_the_certificate_counts(): void
    {
        $this->world();

        $rows = $this->rows();

        $this->assertCount(3, $rows);
        $this->assertSame(3, $rows[self::P1]['lines_count']);
        $this->assertSame('complete', $rows[self::P1]['landed_state']);
        $this->assertSame('SH-1111', $rows[self::P1]['shipment']['reference']);
        // LOT-A (confirmed, matched trimmed and case-insensitively), lot-b (extracted = waiting), no lot (nothing to match).
        $this->assertSame([1, 1], [$rows[self::P1]['coa_confirmed'], $rows[self::P1]['coa_pending']]);
        $this->assertSame('incomplete', $rows[self::P2]['landed_state']);
        $this->assertSame('none', $rows[self::P3]['landed_state']);
        $this->assertNull($rows[self::P3]['shipment']);
        $this->assertSame([0, 0], [$rows[self::P3]['coa_confirmed'], $rows[self::P3]['coa_pending']], 'a rejected certificate is neither confirmed nor waiting');
        $this->assertSame('Nile Chemicals', $rows[self::P1]['supplier']);
    }

    public function test_the_filters_narrow_by_landed_state_certificates_status_supplier_search_and_date(): void
    {
        $this->world();

        $this->assertSame([self::P3], array_keys($this->rows('?landed=none')));
        $this->assertEqualsCanonicalizing([self::P1, self::P2], array_keys($this->rows('?landed=recorded')));
        $this->assertSame([self::P1], array_keys($this->rows('?coa=partial')));
        $this->assertSame([self::P1], array_keys($this->rows('?coa=pending')));
        $this->assertEqualsCanonicalizing([self::P2, self::P3], array_keys($this->rows('?coa=none')));
        $this->assertSame([self::P2], array_keys($this->rows('?status=draft')));
        $this->assertSame([self::P3], array_keys($this->rows('?search=Delta')));
        $this->assertSame([self::P1], array_keys($this->rows('?search=INV-1111')));
        $this->assertSame([self::P3], array_keys($this->rows('?purchase_date_from=2026-11-21')));
        $this->assertSame([self::P2], array_keys($this->rows('?purchase_date_to=2026-11-15')));
        $this->assertSame([], $this->rows('?search=nothing-matches-this'));
    }

    public function test_a_fully_certified_purchase_is_filtered_as_complete(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-A');
        $this->line(self::P1, $this->products['B']->uuid, 'LOT-B');
        $this->certificate('A', 'lot-a', CoaExtractionStatus::Confirmed);
        $this->certificate('B', 'LOT-B', CoaExtractionStatus::Confirmed);
        $this->line(self::P2, $this->products['A']->uuid, 'LOT-OTHER');

        $this->assertSame([self::P1], array_keys($this->rows('?coa=complete')));
    }

    public function test_the_list_sorts_by_date_and_by_confirmed_certificates(): void
    {
        $this->world();

        $this->assertSame([self::P3, self::P1, self::P2], array_keys($this->rows('?sort=date&dir=desc')), 'newest first: 2026-11-25, 2026-11-20, 2026-11-10');
        $this->assertSame(self::P1, array_key_first($this->rows('?sort=coa&dir=desc')));
    }

    public function test_the_page_shows_each_line_with_the_engines_delivered_cost_and_the_certificate_state(): void
    {
        $this->world();

        $this->get(route('shipments.intake.show', self::P1))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Landed/Intake/Show')
            ->where('purchase.invoice_number', 'INV-1111')
            ->where('purchase.supplier', 'Nile Chemicals')
            ->where('landed.state', 'complete')
            ->where('landed.shipment.reference', 'SH-1111')
            ->has('lines', 3)
            ->where('lines.0.material.name', 'Intake A')
            ->where('lines.0.delivered.value', '112')
            ->where('lines.0.coa.state', 'confirmed')
            ->where('lines.0.coa.href', fn (string $href): bool => str_starts_with($href, '/coa/'))
            ->where('lines.1.delivered.value', '222')
            ->where('lines.1.coa.state', 'extracted')
            ->where('lines.2.delivered.value', '332')
            ->where('lines.2.coa.state', 'no_lot'));
    }

    public function test_an_incomplete_shipment_shows_no_figure_and_no_shipment_says_so(): void
    {
        $this->world();

        $this->get(route('shipments.intake.show', self::P2))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('landed.state', 'incomplete')
            ->where('lines.0.delivered.state', 'incomplete')
            ->where('lines.0.delivered.value', null));

        $this->get(route('shipments.intake.show', self::P3))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('landed.state', 'none')
            ->where('landed.shipment', null)
            ->where('lines.0.delivered.state', 'none')
            ->where('lines.0.delivered.value', null)
            ->where('lines.0.coa.state', 'rejected')
            ->where('landed.record_href', fn (string $href): bool => str_contains($href, 'purchase='.self::P3)));
    }

    public function test_a_line_whose_product_is_not_linked_to_a_material_and_a_lot_without_a_certificate_are_told_apart(): void
    {
        $orphan = SanadProduct::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Unlinked product']);
        $this->line(self::P1, $orphan->uuid, 'LOT-U');
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-NEW');
        $this->certificate('B', 'LOT-NEW', CoaExtractionStatus::Confirmed);

        $this->get(route('shipments.intake.show', self::P1))->assertOk()->assertInertia(function (AssertableInertia $page): void {
            $lines = collect($page->toArray()['props']['lines'])->keyBy(fn (array $line): string => (string) $line['lot']);
            $this->assertSame('no_material', $lines['LOT-U']['coa']['state']);
            $this->assertSame('Unlinked product', $lines['LOT-U']['product']);
            // The same lot number on ANOTHER material's certificate does not count: the match is by material and lot.
            $this->assertSame('none', $lines['LOT-NEW']['coa']['state']);
            $this->assertStringContainsString('upload=1', $lines['LOT-NEW']['coa']['upload_href']);
            $this->assertNull($lines['LOT-NEW']['coa']['href']);
        });
    }

    public function test_the_newest_confirmed_certificate_wins_over_a_waiting_or_rejected_one(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-A');
        $this->certificate('A', 'LOT-A', CoaExtractionStatus::Rejected, '2026-11-22 10:00:00');
        $confirmed = $this->certificate('A', 'LOT-A', CoaExtractionStatus::Confirmed, '2026-11-18 10:00:00');
        $this->certificate('A', 'LOT-A', null, '2026-11-23 10:00:00');

        $this->get(route('shipments.intake.show', self::P1))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lines.0.coa.state', 'confirmed')
            ->where('lines.0.coa.href', route('coa.show', $confirmed->id, false)));
    }

    public function test_an_unknown_purchase_is_not_found(): void
    {
        $this->get(route('shipments.intake.show', self::P3))->assertNotFound();
        $this->get('/shipments/intake/not-a-uuid')->assertNotFound();
    }

    public function test_the_new_shipment_form_opens_linked_to_the_purchase_with_its_header_filled_from_the_cache(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-A', ['currency' => 'USD', 'purchase_date' => '2026-11-12']);

        $this->get(route('shipments.index', ['purchase' => self::P1]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('prefill.sanad_purchase_uuid', self::P1)
            ->where('prefill.supplier_name', 'Nile Chemicals')
            ->where('prefill.supplier_ref', 'INV-1111')
            ->where('prefill.shipment_date', '2026-11-12')
            ->where('prefill.currency', 'USD'));
        $this->get(route('shipments.index', ['purchase' => self::P3]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('prefill', null));
        $this->get(route('shipments.index', ['purchase' => 'garbage']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('prefill', null));
    }

    public function test_the_certificate_upload_opens_with_the_material_of_the_lot_chosen(): void
    {
        $this->get(route('coa.index', ['upload' => 1, 'trade_material_id' => $this->materials['B']->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('uploadPreset.trade_material_id', $this->materials['B']->id)
            ->where('uploadPreset.label', 'Intake B'));
        $this->get(route('coa.index', ['trade_material_id' => $this->materials['B']->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('uploadPreset', null));
    }

    public function test_a_role_without_the_cost_group_cannot_open_the_screen(): void
    {
        $this->world();
        $this->actingAs(User::factory()->create(['role' => 'production']));

        $this->get(route('shipments.intake.index'))->assertForbidden();
        $this->get(route('shipments.intake.show', self::P1))->assertForbidden();
    }
}
