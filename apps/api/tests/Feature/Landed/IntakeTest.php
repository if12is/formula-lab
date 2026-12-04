<?php

namespace Tests\Feature\Landed;

use App\Enums\Coa\CoaExtractionStatus;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Enums\SourceKind;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Models\CoaExtraction;
use App\Models\CoaExtractionEvent;
use App\Models\CoaLotLink;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * S-11: the Sanad purchases at intake with their landed cost (the engine's figure of the shipment recorded for the purchase) and the certificate
 * of analysis of each line. Sanad's `batch_number` is an internal id made at receipt, NOT the supplier's lot, so a certificate is tied to a line only by
 * the supplier lot (`supplier_lot_no`, a PROBABLE match never verified by the system) or by a person's recorded link (verified). TEST-FIXTURE numbers, the same shipment as ShipmentLandedCostTest: A 1000 kg x 2 USD, B 500 kg x 4 USD, C 500 kg x 6 USD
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
    private function line(string $purchase, string $product, ?string $supplierLot, array $over = []): SanadPurchaseLine
    {
        return SanadPurchaseLine::factory()->create(array_merge([
            'tenant_id' => $this->tenant->id, 'sanad_purchase_uuid' => $purchase, 'sanad_supplier_uuid' => $this->supplier->uuid,
            'sanad_product_uuid' => $product, 'supplier_lot_no' => $supplierLot, 'batch_number' => 'BTH-2026-'.fake()->unique()->numerify('#####'),
            'invoice_number' => 'INV-'.substr($purchase, 0, 4),
        ], $over));
    }

    private function link(SanadPurchaseLine $line, CoaExtraction $coa, string $reason = 'checked on the container', ?string $at = null): CoaLotLink
    {
        return CoaLotLink::factory()->create(['tenant_id' => $this->tenant->id, 'sanad_purchase_line_uuid' => $line->sanad_uuid, 'coa_extraction_id' => $coa->id, 'reason' => $reason, 'linked_at' => $at ?? '2026-11-21 10:00:00']);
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

    /** @var array<string, SanadPurchaseLine> */
    private array $lines = [];

    /**
     * P1 complete shipment + 3 lines: A (supplier lot LOT-A, a confirmed certificate a person linked = verified), B (lot-b, a waiting certificate with an equal
     * lot nobody linked = probable), C (no supplier lot, a waiting certificate a person linked = verified, waiting). P2 incomplete shipment, P3 none.
     */
    private function world(): void
    {
        $this->lines['A'] = $this->line(self::P1, $this->products['A']->uuid, 'LOT-A');
        $this->lines['B'] = $this->line(self::P1, $this->products['B']->uuid, 'lot-b');
        $this->lines['C'] = $this->line(self::P1, $this->products['C']->uuid, null);
        $this->shipmentFor(self::P1);
        $this->link($this->lines['A'], $this->certificate('A', '  lot-a ', CoaExtractionStatus::Confirmed));
        $this->certificate('B', 'LOT-B', null);
        $this->link($this->lines['C'], $this->certificate('C', 'ANY-LOT', null), 'the supplier sent the certificate with the delivery note');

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
        // A: linked by a person to a confirmed certificate. C: linked by a person to one waiting. B: only a probable lot match, which is neither.
        $this->assertSame([1, 1, 1], [$rows[self::P1]['coa_confirmed'], $rows[self::P1]['coa_pending'], $rows[self::P1]['coa_probable']]);
        $this->assertSame('incomplete', $rows[self::P2]['landed_state']);
        $this->assertSame('none', $rows[self::P3]['landed_state']);
        $this->assertNull($rows[self::P3]['shipment']);
        $this->assertSame([0, 0, 0], [$rows[self::P3]['coa_confirmed'], $rows[self::P3]['coa_pending'], $rows[self::P3]['coa_probable']], 'a rejected certificate is neither confirmed, waiting nor a probable match worth showing');
        $this->assertSame('Nile Chemicals', $rows[self::P1]['supplier']);
    }

    public function test_the_filters_narrow_by_landed_state_certificates_status_supplier_search_and_date(): void
    {
        $this->world();

        $this->assertSame([self::P3], array_keys($this->rows('?landed=none')));
        $this->assertEqualsCanonicalizing([self::P1, self::P2], array_keys($this->rows('?landed=recorded')));
        $this->assertSame([self::P1], array_keys($this->rows('?coa=partial')));
        $this->assertSame([self::P1], array_keys($this->rows('?coa=pending')));
        $this->assertSame([self::P1], array_keys($this->rows('?coa=probable')));
        $this->assertEqualsCanonicalizing([self::P2, self::P3], array_keys($this->rows('?coa=none')));
        $this->assertSame([self::P2], array_keys($this->rows('?status=draft')));
        $this->assertSame([self::P3], array_keys($this->rows('?search=Delta')));
        $this->assertSame([self::P1], array_keys($this->rows('?search=INV-1111')));
        $this->assertSame([self::P3], array_keys($this->rows('?purchase_date_from=2026-11-21')));
        $this->assertSame([self::P2], array_keys($this->rows('?purchase_date_to=2026-11-15')));
        $this->assertSame([], $this->rows('?search=nothing-matches-this'));
    }

    public function test_a_purchase_whose_every_line_is_linked_to_a_confirmed_certificate_is_filtered_as_complete(): void
    {
        $a = $this->line(self::P1, $this->products['A']->uuid, 'LOT-A');
        $b = $this->line(self::P1, $this->products['B']->uuid, 'LOT-B');
        $this->link($a, $this->certificate('A', 'lot-a', CoaExtractionStatus::Confirmed));
        $this->link($b, $this->certificate('B', 'LOT-B', CoaExtractionStatus::Confirmed));
        $this->line(self::P2, $this->products['A']->uuid, 'LOT-OTHER');

        $this->assertSame([self::P1], array_keys($this->rows('?coa=complete')));
    }

    public function test_a_lot_match_alone_never_completes_a_purchase(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-A');
        $this->certificate('A', 'lot-a', CoaExtractionStatus::Confirmed);

        $this->assertSame([], $this->rows('?coa=complete'));
        $this->assertSame([self::P1], array_keys($this->rows('?coa=probable')));
        $this->assertSame([0, 1], [$this->rows()[self::P1]['coa_confirmed'], $this->rows()[self::P1]['coa_probable']]);
    }

    public function test_the_list_sorts_by_date_and_by_confirmed_certificates(): void
    {
        $this->world();

        $this->assertSame([self::P3, self::P1, self::P2], array_keys($this->rows('?sort=date&dir=desc')), 'newest first: 2026-11-25, 2026-11-20, 2026-11-10');
        $this->assertSame(self::P1, array_key_first($this->rows('?sort=coa&dir=desc')));
    }

    public function test_the_page_shows_each_line_with_the_engines_delivered_cost_and_how_its_certificate_is_linked(): void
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
            ->where('lines.0.supplier_lot_no', 'LOT-A')
            ->where('lines.0.receipt_id', fn (string $id): bool => str_starts_with($id, 'BTH-2026-'))
            ->where('lines.0.coa.link', 'verified')
            ->where('lines.0.coa.status', 'confirmed')
            ->where('lines.0.coa.verified.reason', 'checked on the container')
            ->where('lines.0.coa.href', fn (string $href): bool => str_starts_with($href, '/coa/'))
            ->where('lines.1.delivered.value', '222')
            ->where('lines.1.coa.link', 'probable')
            ->where('lines.1.coa.status', 'extracted')
            ->where('lines.1.coa.verified', null)
            ->where('lines.2.delivered.value', '332')
            ->where('lines.2.supplier_lot_no', null)
            ->where('lines.2.coa.link', 'verified')
            ->where('lines.2.coa.status', 'extracted'));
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
            ->where('lines.0.coa.link', 'probable')
            ->where('lines.0.coa.status', 'rejected')
            ->where('landed.record_href', fn (string $href): bool => str_contains($href, 'purchase='.self::P3)));
    }

    public function test_sanads_receipt_batch_number_is_never_taken_for_the_suppliers_lot(): void
    {
        // The certificate's lot equals Sanad's batch_number, but the line has no supplier lot: nothing is matched, not even as probable.
        $this->line(self::P1, $this->products['A']->uuid, null, ['batch_number' => 'BTH-2026-00001']);
        $this->certificate('A', 'BTH-2026-00001', CoaExtractionStatus::Confirmed);

        $this->get(route('shipments.intake.show', self::P1))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lines.0.receipt_id', 'BTH-2026-00001')
            ->where('lines.0.supplier_lot_no', null)
            ->where('lines.0.coa.link', 'unlinked')
            ->where('lines.0.coa.status', null)
            ->where('lines.0.coa.href', null));
        $this->assertSame([0, 0, 0], [$this->rows()[self::P1]['coa_confirmed'], $this->rows()[self::P1]['coa_pending'], $this->rows()[self::P1]['coa_probable']]);
    }

    public function test_a_line_whose_product_is_not_linked_to_a_material_and_a_supplier_lot_without_a_certificate_are_told_apart(): void
    {
        $orphan = SanadProduct::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Unlinked product']);
        $this->line(self::P1, $orphan->uuid, 'LOT-U');
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-NEW');
        $this->certificate('B', 'LOT-NEW', CoaExtractionStatus::Confirmed);

        $this->get(route('shipments.intake.show', self::P1))->assertOk()->assertInertia(function (AssertableInertia $page): void {
            $lines = collect($page->toArray()['props']['lines'])->keyBy(fn (array $line): string => (string) $line['supplier_lot_no']);
            $this->assertSame('no_material', $lines['LOT-U']['coa']['link']);
            $this->assertNull($lines['LOT-U']['coa']['link_url']);
            $this->assertSame('Unlinked product', $lines['LOT-U']['product']);
            // The same lot number on ANOTHER material's certificate does not count: the match is by material and lot.
            $this->assertSame('unlinked', $lines['LOT-NEW']['coa']['link']);
            $this->assertStringContainsString('upload=1', $lines['LOT-NEW']['coa']['upload_href']);
            $this->assertStringContainsString('lot=LOT-NEW', $lines['LOT-NEW']['coa']['upload_href']);
            $this->assertNull($lines['LOT-NEW']['coa']['href']);
        });
    }

    public function test_the_lot_a_person_confirmed_on_review_is_the_one_compared_not_the_one_the_model_read(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, 'lot-d');
        $read = $this->certificate('A', 'MISREAD', null);
        CoaExtractionEvent::factory()->create(['coa_extraction_id' => $read->id, 'status' => CoaExtractionStatus::Confirmed, 'decisions' => ['lot_no' => ' LOT-D ', 'valid_from' => '2026-11-01', 'fields' => []]]);

        $this->get(route('shipments.intake.show', self::P1))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lines.0.coa.link', 'probable')
            ->where('lines.0.coa.status', 'confirmed')
            ->where('lines.0.coa.href', route('coa.show', $read->id, false)));
    }

    public function test_among_probable_matches_a_confirmed_certificate_wins_over_a_waiting_or_rejected_one(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-A');
        $this->certificate('A', 'LOT-A', CoaExtractionStatus::Rejected, '2026-11-22 10:00:00');
        $confirmed = $this->certificate('A', 'LOT-A', CoaExtractionStatus::Confirmed, '2026-11-18 10:00:00');
        $this->certificate('A', 'LOT-A', null, '2026-11-23 10:00:00');

        $this->get(route('shipments.intake.show', self::P1))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lines.0.coa.link', 'probable')
            ->where('lines.0.coa.status', 'confirmed')
            ->where('lines.0.coa.href', route('coa.show', $confirmed->id, false)));
    }

    public function test_a_persons_link_wins_over_a_probable_match_and_the_newest_link_is_the_one_in_force(): void
    {
        $line = $this->line(self::P1, $this->products['A']->uuid, 'LOT-A');
        $this->certificate('A', 'LOT-A', CoaExtractionStatus::Confirmed);
        $first = $this->certificate('A', 'OTHER', CoaExtractionStatus::Rejected);
        $second = $this->certificate('A', 'ANOTHER', CoaExtractionStatus::Confirmed);
        $this->link($line, $first, 'first decision', '2026-11-21 10:00:00');
        $this->link($line, $second, 'corrected decision', '2026-11-22 10:00:00');

        $this->get(route('shipments.intake.show', self::P1))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lines.0.coa.link', 'verified')
            ->where('lines.0.coa.href', route('coa.show', $second->id, false))
            ->where('lines.0.coa.verified.reason', 'corrected decision'));
        $this->assertSame(2, CoaLotLink::query()->count(), 'the earlier decision stays in the record');
    }

    public function test_an_unknown_purchase_is_not_found(): void
    {
        $this->get(route('shipments.intake.show', self::P3))->assertNotFound();
        $this->get('/shipments/intake/not-a-uuid')->assertNotFound();
    }

    public function test_a_person_links_a_certificate_to_a_line_with_a_reason_and_the_record_keeps_who_and_when(): void
    {
        $this->actingAs($user = User::factory()->create(['role' => 'admin']));
        $line = $this->line(self::P1, $this->products['A']->uuid, null);
        $coa = $this->certificate('A', 'X-1', CoaExtractionStatus::Confirmed);

        $this->post(route('shipments.intake.coa-link', $line->sanad_uuid), ['coa_extraction_id' => $coa->id, 'reason' => '  Checked the lot printed on the drum  '])->assertRedirect()->assertSessionHas('success');

        $link = CoaLotLink::query()->sole();
        $this->assertSame([$line->sanad_uuid, $coa->id, $user->id, 'Checked the lot printed on the drum', $this->tenant->id], [$link->sanad_purchase_line_uuid, $link->coa_extraction_id, $link->linked_by, $link->reason, $link->tenant_id]);
        $this->get(route('shipments.intake.show', self::P1))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lines.0.coa.link', 'verified')
            ->where('lines.0.coa.verified.by', $user->name));
    }

    public function test_linking_needs_a_certificate_and_a_reason(): void
    {
        $line = $this->line(self::P1, $this->products['A']->uuid, null);
        $coa = $this->certificate('A', 'X-1', null);

        $this->from('/x')->post(route('shipments.intake.coa-link', $line->sanad_uuid), ['coa_extraction_id' => $coa->id, 'reason' => '   '])->assertSessionHasErrors('reason');
        $this->from('/x')->post(route('shipments.intake.coa-link', $line->sanad_uuid), ['reason' => 'why'])->assertSessionHasErrors('coa_extraction_id');
        $this->from('/x')->post(route('shipments.intake.coa-link', $line->sanad_uuid), ['coa_extraction_id' => self::P3, 'reason' => 'why'])->assertSessionHasErrors('coa_extraction_id');
        $this->assertSame(0, CoaLotLink::query()->count());
    }

    public function test_a_certificate_of_another_material_and_a_line_without_a_material_cannot_be_linked(): void
    {
        $line = $this->line(self::P1, $this->products['A']->uuid, null);
        $other = $this->certificate('B', 'X-1', CoaExtractionStatus::Confirmed);
        $orphanLine = $this->line(self::P2, SanadProduct::factory()->create(['tenant_id' => $this->tenant->id])->uuid, null);

        $this->from('/x')->post(route('shipments.intake.coa-link', $line->sanad_uuid), ['coa_extraction_id' => $other->id, 'reason' => 'why'])->assertSessionHas('error', __('landed.exceptions.certificate_of_another_material'));
        $this->from('/x')->post(route('shipments.intake.coa-link', $orphanLine->sanad_uuid), ['coa_extraction_id' => $other->id, 'reason' => 'why'])->assertSessionHas('error', __('landed.exceptions.line_not_linked_to_material'));
        $this->post(route('shipments.intake.coa-link', self::P3), ['coa_extraction_id' => $other->id, 'reason' => 'why'])->assertNotFound();
        $this->assertSame(0, CoaLotLink::query()->count());
    }

    public function test_the_link_record_cannot_be_edited_or_deleted_even_with_raw_sql(): void
    {
        $line = $this->line(self::P1, $this->products['A']->uuid, null);
        $link = $this->link($line, $this->certificate('A', 'X-1', null));

        try {
            $link->update(['reason' => 'changed']);
            $this->fail('the model must refuse an update');
        } catch (ImmutableRecordException) {
            $this->assertSame('checked on the container', $link->fresh()->reason);
        }
        $this->expectException(QueryException::class);
        DB::table('coa_lot_links')->where('id', $link->id)->update(['reason' => 'raw']);
    }

    public function test_the_certificate_selector_offers_only_the_lines_material_found_by_lot_file_or_supplier(): void
    {
        $line = $this->line(self::P1, $this->products['A']->uuid, null);
        $mine = $this->certificate('A', 'LOT-77', CoaExtractionStatus::Confirmed);
        $this->certificate('A', 'LOT-88', null);
        $this->certificate('B', 'LOT-77', CoaExtractionStatus::Confirmed);

        $all = $this->getJson(route('shipments.intake.coa-options', $line->sanad_uuid))->assertOk()->json();
        $this->assertCount(2, $all);
        $found = $this->getJson(route('shipments.intake.coa-options', ['line' => $line->sanad_uuid, 'q' => 'lot-77']))->assertOk()->json();
        $this->assertSame([$mine->id], array_column($found, 'value'));
        $this->assertStringContainsString('LOT-77', $found[0]['label']);
        $this->assertSame([], $this->getJson(route('shipments.intake.coa-options', ['line' => $line->sanad_uuid, 'q' => 'nothing-here']))->json());
        $this->getJson(route('shipments.intake.coa-options', self::P3))->assertNotFound();
    }

    public function test_a_draft_shipment_is_made_from_the_purchase_header_only_and_only_once(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, 'LOT-A', ['currency' => 'USD', 'purchase_date' => '2026-11-12']);

        $response = $this->post(route('shipments.intake.draft-shipment', self::P1));

        $shipment = Shipment::query()->where('sanad_purchase_uuid', self::P1)->sole();
        $response->assertRedirect(route('shipments.show', $shipment))->assertSessionHas('success');
        $this->assertSame(['DRAFT-INV-1111', 'Nile Chemicals', 'INV-1111', '2026-11-12', 'USD', 'table'], [$shipment->reference, $shipment->supplier_name, $shipment->supplier_ref, $shipment->shipment_date->toDateString(), $shipment->currency, $shipment->fx_mode]);
        $this->assertSame(SourceKind::SanadPurchases->value, $shipment->source->kind);
        $this->assertSame([0, 0], [$shipment->lines()->count(), $shipment->charges()->count()], 'no lines or charges are invented');
        $this->get(route('shipments.intake.show', self::P1))->assertInertia(fn (AssertableInertia $page) => $page->where('landed.state', 'incomplete')->where('lines.0.delivered.value', null));

        $this->from('/x')->post(route('shipments.intake.draft-shipment', self::P1))->assertSessionHas('error');
        $this->assertSame(1, Shipment::query()->where('sanad_purchase_uuid', self::P1)->count());
        $this->post(route('shipments.intake.draft-shipment', self::P3))->assertNotFound();
    }

    public function test_a_purchase_in_a_currency_the_shipments_do_not_support_gets_no_draft(): void
    {
        $this->line(self::P1, $this->products['A']->uuid, null, ['currency' => 'XXX']);

        $this->from('/x')->post(route('shipments.intake.draft-shipment', self::P1))->assertSessionHas('error');
        $this->assertSame(0, Shipment::query()->count());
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

    public function test_the_certificate_upload_opens_with_the_material_and_the_suppliers_lot_of_the_line_filled_in(): void
    {
        $this->get(route('coa.index', ['upload' => 1, 'trade_material_id' => $this->materials['B']->id, 'lot' => ' LOT-B7 ']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('uploadPreset.trade_material_id', $this->materials['B']->id)
            ->where('uploadPreset.label', 'Intake B')
            ->where('uploadPreset.lot', 'LOT-B7'));
        $this->get(route('coa.index', ['upload' => 1, 'trade_material_id' => $this->materials['B']->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('uploadPreset.lot', null));
        $this->get(route('coa.index', ['trade_material_id' => $this->materials['B']->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('uploadPreset', null));
    }

    public function test_a_role_without_the_cost_group_cannot_open_the_screen(): void
    {
        $this->world();
        $this->actingAs(User::factory()->create(['role' => 'production']));

        $this->get(route('shipments.intake.index'))->assertForbidden();
        $this->get(route('shipments.intake.show', self::P1))->assertForbidden();
        $this->post(route('shipments.intake.draft-shipment', self::P1))->assertForbidden();
        $this->post(route('shipments.intake.coa-link', self::P3), [])->assertForbidden();
        $this->getJson(route('shipments.intake.coa-options', self::P3))->assertForbidden();
    }
}
