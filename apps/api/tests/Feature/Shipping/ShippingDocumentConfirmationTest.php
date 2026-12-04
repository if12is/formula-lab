<?php

namespace Tests\Feature\Shipping;

use App\Enums\Shipping\ShippingDocumentStatus;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Exceptions\Domain\ShippingDocumentException;
use App\Models\ExchangeRate;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\ShippingDocumentEvent;
use App\Models\ShippingDocumentExtraction;
use App\Models\TradeMaterial;
use App\Services\Landed\ShipmentCostService;
use App\Services\Landed\ShipmentService;
use App\Services\Shipping\ShippingDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShippingDocumentFixtures;
use Tests\TestCase;

/**
 * P-12: a person confirms a reading and only then a shipment exists; the landed cost is the engine's, never the model's. TEST-FIXTURE figures,
 * hand-computed at 50 EGP/USD: Glycerin 2000 kg x 1.15 USD = 2300 USD = 115000 EGP; SLES 1000 kg x 0.98 USD = 980 USD = 49000 EGP; freight 450 USD =
 * 22500 EGP and insurance 60 USD = 3000 EGP, both by weight (2/3 and 1/3): Glycerin 15000 + 2000, SLES 7500 + 1000.
 * Delivered with VAT off: Glycerin (115000 + 17000) / 2000 = 66 EGP/kg; SLES (49000 + 8500) / 1000 = 57.5 EGP/kg; total 164000 + 25500 = 189500 EGP.
 */
class ShippingDocumentConfirmationTest extends TestCase
{
    use BuildsShippingDocumentFixtures, RefreshDatabase;

    private TradeMaterial $glycerin;

    private TradeMaterial $sles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpShippingDocuments();
        $this->glycerin = TradeMaterial::factory()->create(['trade_name' => 'Glycerin USP']);
        $this->sles = TradeMaterial::factory()->create(['trade_name' => 'SLES 70']);
    }

    /** @return array<string, mixed> */
    private function header(array $override = []): array
    {
        return ['reference' => 'INV-2026-0457', 'supplier_name' => 'Delta Chemicals Co', 'supplier_ref' => null, 'shipment_date' => '2026-11-15', 'currency' => 'USD', 'confidence' => 'L2_supplier_tds', ...$override];
    }

    /** @return list<array<string, mixed>> */
    private function lines(): array
    {
        return [
            ['index' => 1, 'decision' => 'accept', 'trade_material_id' => $this->glycerin->id, 'quantity' => '2000', 'unit' => 'kg', 'unit_price' => '1.15', 'packages' => null],
            ['index' => 2, 'decision' => 'accept', 'trade_material_id' => $this->sles->id, 'quantity' => '1000', 'unit' => 'kg', 'unit_price' => '0.98', 'packages' => null],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function charges(): array
    {
        return [
            ['index' => 1, 'decision' => 'accept', 'type' => 'freight', 'amount' => '450.00', 'currency' => 'USD', 'allocation_basis' => 'weight', 'vat_base' => false],
            ['index' => 2, 'decision' => 'accept', 'type' => 'insurance', 'amount' => '60.00', 'currency' => 'USD', 'allocation_basis' => 'weight', 'vat_base' => false],
        ];
    }

    private function confirm(ShippingDocumentExtraction $extraction): Shipment
    {
        $id = app(ShippingDocumentService::class)->confirm($extraction, $this->header(), $this->lines(), $this->charges(), null);

        return Shipment::query()->findOrFail($id);
    }

    public function test_confirming_creates_the_shipment_and_the_engine_computes_the_landed_cost(): void
    {
        ExchangeRate::factory()->create(['rate' => '50', 'rate_date' => '2026-11-01']);
        $extraction = $this->readInvoice();

        $shipment = $this->confirm($extraction);

        $this->assertSame(ShippingDocumentStatus::Confirmed, $extraction->status());
        $this->assertSame(['INV-2026-0457', 'USD', 'table', 'supplier_invoice'], [$shipment->reference, $shipment->currency, $shipment->fx_mode, $shipment->source->kind]);
        $this->assertSame(['2000', '1000'], $shipment->lines->pluck('quantity')->map(fn ($q) => rtrim(rtrim($q, '0'), '.'))->all());
        $this->assertSame(['freight', 'insurance'], $shipment->charges->map(fn (ShipmentCharge $charge): string => $charge->type->value)->all());
        $this->assertSame(['L2_supplier_tds'], $shipment->lines->pluck('confidence')->map(fn ($c) => $c->value)->unique()->values()->all());

        // The document does not decide the input VAT: the engine says so, and no delivered cost is shown (never a guess).
        $preview = app(ShipmentCostService::class)->preview($shipment->fresh());
        $this->assertFalse($preview['ok']);
        $this->assertSame([null, null], array_column($preview['lines'], 'delivered_unit_cost'));

        // The person decides it on the shipment screen; the engine then computes the figures worked out by hand above.
        app(ShipmentService::class)->update($shipment, ['vat_mode' => 'disabled', 'vat_rate_pct' => null]);
        $preview = app(ShipmentCostService::class)->preview($shipment->fresh());

        $this->assertTrue($preview['ok'], json_encode($preview['missing']));
        $this->assertSame(['Glycerin USP' => '66', 'SLES 70' => '57.5'], collect($preview['lines'])->mapWithKeys(fn (array $line): array => [$line['material'] => $line['delivered_unit_cost']['value']])->all());
        $this->assertSame(['164000', '25500', '189500'], [$preview['totals']['invoiceValueEgp'], $preview['totals']['chargesEgp'], $preview['totals']['deliveredValueEgp']]);
    }

    public function test_the_decision_of_every_row_and_what_the_person_changed_are_kept_in_the_confirming_event(): void
    {
        $extraction = $this->readInvoice();
        $lines = $this->lines();
        $lines[0]['unit_price'] = '1.20';
        $lines[1] = ['index' => 2, 'decision' => 'reject'];
        $charges = $this->charges();
        $charges[1] = ['index' => 2, 'decision' => 'reject'];

        $shipmentId = app(ShippingDocumentService::class)->confirm($extraction, $this->header(), $lines, [$charges[0], $charges[1]], null);

        $event = ShippingDocumentEvent::query()->where('status', 'confirmed')->sole();
        $this->assertSame($shipmentId, $event->shipment_id);
        $this->assertSame(1, ShipmentLine::query()->count());
        $this->assertSame(1, ShipmentCharge::query()->count());
        $this->assertTrue($event->decisions['lines'][0]['edited']);
        $this->assertSame('reject', $event->decisions['lines'][1]['decision']);
        $this->assertFalse($event->decisions['charges'][0]['edited']);
        $this->assertSame('weight', $event->decisions['charges'][0]['allocation_basis']);
    }

    public function test_a_reading_is_decided_once(): void
    {
        $extraction = $this->readInvoice();
        $this->confirm($extraction);

        $this->expectException(ShippingDocumentException::class);
        $this->confirm($extraction);
    }

    public function test_at_least_one_line_must_be_confirmed_and_nothing_is_created_otherwise(): void
    {
        $extraction = $this->readInvoice();

        try {
            app(ShippingDocumentService::class)->confirm($extraction, $this->header(), [['index' => 1, 'decision' => 'reject'], ['index' => 2, 'decision' => 'reject']], [], null);
            $this->fail('A confirmation with no accepted line must be refused.');
        } catch (ShippingDocumentException) {
        }

        $this->assertSame(0, Shipment::query()->count());
        $this->assertSame(ShippingDocumentStatus::Extracted, $extraction->status());
    }

    public function test_a_rejection_creates_no_shipment_and_keeps_the_reason(): void
    {
        $extraction = $this->readInvoice();

        app(ShippingDocumentService::class)->reject($extraction, 'Wrong shipment', null);

        $this->assertSame(ShippingDocumentStatus::Rejected, $extraction->status());
        $this->assertSame('Wrong shipment', $extraction->currentEvent()->reason);
        $this->assertSame(0, Shipment::query()->count());
        $this->expectException(ShippingDocumentException::class);
        app(ShippingDocumentService::class)->reject($extraction, 'again', null);
    }

    public function test_the_http_confirmation_needs_every_row_decided_and_the_fields_of_an_accepted_row(): void
    {
        $extraction = $this->readInvoice();
        $url = route('shipping-documents.confirm', $extraction);
        $lines = $this->lines();
        $lines[1] = ['index' => 2, 'decision' => 'accept', 'trade_material_id' => null, 'quantity' => '1000', 'unit' => 'kg', 'unit_price' => null];
        $charges = $this->charges();
        $charges[0]['allocation_basis'] = null;

        $this->post($url, [...$this->header(), 'lines' => [$lines[0]], 'charges' => $this->charges()])->assertSessionHasErrors('lines');
        $this->post($url, [...$this->header(), 'lines' => $lines, 'charges' => $charges])
            ->assertSessionHasErrors(['lines.1.trade_material_id', 'lines.1.unit_price', 'charges.0.allocation_basis']);
        $this->post($url, [...$this->header(['confidence' => '']), 'lines' => $this->lines(), 'charges' => $this->charges()])->assertSessionHasErrors('confidence');

        $this->assertSame(0, Shipment::query()->count());
    }

    public function test_the_http_confirmation_creates_the_shipment_and_opens_it(): void
    {
        $extraction = $this->readInvoice();

        $response = $this->post(route('shipping-documents.confirm', $extraction), [...$this->header(), 'lines' => $this->lines(), 'charges' => $this->charges()]);

        $shipment = Shipment::query()->sole();
        $response->assertRedirect(route('shipments.show', $shipment));
        $this->get(route('shipping-documents.show', $extraction))->assertInertia(fn ($page) => $page
            ->where('extraction.status', 'confirmed')
            ->where('decided.shipment.id', $shipment->id));
    }

    public function test_the_events_of_a_reading_are_append_only(): void
    {
        $extraction = $this->readInvoice();

        $this->expectException(ImmutableRecordException::class);
        $extraction->events()->first()->update(['reason' => 'rewritten']);
    }
}
