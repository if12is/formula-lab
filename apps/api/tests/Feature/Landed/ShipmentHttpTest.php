<?php

namespace Tests\Feature\Landed;

use App\Exceptions\Domain\ShipmentException;
use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Source;
use App\Models\TradeMaterial;
use App\Models\User;
use App\Services\Landed\ShipmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** G-07: the shipment screens' endpoints: validation, the audit trail, the list, the editor, the material price area and who may see them. */
class ShipmentHttpTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function header(array $override = []): array
    {
        return $override + [
            'reference' => 'SH-TEST-1',
            'supplier_name' => 'Test supplier',
            'shipment_date' => '2026-03-10',
            'currency' => 'EGP',
            'source_id' => Source::factory()->create()->id,
            'vat_setting' => 'disabled',
        ];
    }

    public function test_a_shipment_is_created_and_the_header_choices_are_kept(): void
    {
        $response = $this->post(route('shipments.store'), $this->header(['sanad_purchase_uuid' => 'a1b2c3d4-0000-4000-8000-000000000001']));

        $shipment = Shipment::query()->firstOrFail();
        $response->assertRedirect(route('shipments.show', $shipment));
        $this->assertSame(['SH-TEST-1', 'disabled', 'a1b2c3d4-0000-4000-8000-000000000001', 'table'], [$shipment->reference, $shipment->vat_mode->value, $shipment->sanad_purchase_uuid, $shipment->fx_mode]);
        $this->assertNull($shipment->vat_recoverable, 'recoverability is left undecided');
    }

    public function test_a_typed_rate_needs_its_date_source_and_confidence_and_cannot_be_dated_after_the_shipment(): void
    {
        $this->post(route('shipments.store'), $this->header(['currency' => 'USD', 'fx_mode' => 'manual']))
            ->assertSessionHasErrors(['fx_rate', 'fx_rate_date', 'fx_source_id', 'fx_confidence']);

        $this->post(route('shipments.store'), $this->header([
            'currency' => 'USD', 'fx_mode' => 'manual', 'fx_rate' => '50', 'fx_rate_date' => '2026-03-11',
            'fx_source_id' => Source::factory()->create()->id, 'fx_confidence' => 'L3_standard',
        ]))->assertSessionHasErrors(['fx_rate_date' => __('landed.errors.rate_after_shipment')]);

        $this->post(route('shipments.store'), $this->header([
            'currency' => 'USD', 'fx_mode' => 'manual', 'fx_rate' => '0',  'fx_rate_date' => '2026-03-10',
            'fx_source_id' => Source::factory()->create()->id, 'fx_confidence' => 'L3_standard',
        ]))->assertSessionHasErrors(['fx_rate' => __('landed.errors.rate_positive')]);

        $this->assertSame(0, Shipment::query()->count());
    }

    public function test_a_line_and_a_charge_are_saved_and_a_line_of_another_shipment_cannot_be_touched(): void
    {
        $shipment = Shipment::factory()->create();
        $other = Shipment::factory()->create();
        $material = TradeMaterial::factory()->create();

        $this->post(route('shipments.lines.store', $shipment), ['trade_material_id' => $material->id, 'quantity' => '100', 'unit' => 'kg', 'unit_price' => '12.5', 'confidence' => 'L2_supplier_tds'])->assertRedirect();
        $this->post(route('shipments.charges.store', $shipment), ['type' => 'freight', 'mode' => 'amount', 'amount' => '250.50', 'currency' => 'EGP', 'allocation_basis' => 'weight', 'vat_base' => '0', 'confidence' => 'L2_supplier_tds'])->assertRedirect();

        $line = ShipmentLine::query()->firstOrFail();
        $charge = ShipmentCharge::query()->firstOrFail();
        $this->assertSame(['100.000000', '12.500000', null], [$line->quantity, $line->unit_price, $line->volume]);
        $this->assertSame(['250.500000', 'weight'], [$charge->amount, $charge->allocation_basis->value]);

        $this->put(route('shipments.lines.update', [$other, $line]), [])->assertNotFound();
        $this->delete(route('shipments.charges.destroy', [$other, $charge]))->assertNotFound();
        $this->assertSame(1, ShipmentLine::query()->count());
    }

    public function test_a_charge_amount_with_more_places_than_it_can_be_split_in_is_refused_not_rounded(): void
    {
        $shipment = Shipment::factory()->create();

        $this->post(route('shipments.charges.store', $shipment), ['type' => 'freight', 'mode' => 'amount', 'amount' => '10.005', 'currency' => 'EGP', 'allocation_basis' => 'weight', 'vat_base' => '0', 'confidence' => 'L2_supplier_tds'])
            ->assertSessionHasErrors(['amount' => __('landed.errors.amount_places', ['places' => 2])]);
    }

    public function test_only_a_duty_can_be_worked_out_from_the_lines_rates_and_a_duty_rate_needs_its_source(): void
    {
        $shipment = Shipment::factory()->create();
        $material = TradeMaterial::factory()->create();

        $this->post(route('shipments.charges.store', $shipment), ['type' => 'freight', 'mode' => 'line_rates', 'allocation_basis' => 'value', 'vat_base' => '0', 'confidence' => 'L2_supplier_tds'])
            ->assertSessionHasErrors(['mode' => __('landed.errors.line_rates_only_duty')]);
        $this->post(route('shipments.lines.store', $shipment), ['trade_material_id' => $material->id, 'quantity' => '1', 'unit' => 'kg', 'unit_price' => '1', 'duty_rate_pct' => '5', 'confidence' => 'L2_supplier_tds'])
            ->assertSessionHasErrors(['duty_source_id', 'duty_confidence']);
    }

    public function test_every_change_is_in_the_audit_log_and_a_deleted_shipment_takes_its_lines_with_it(): void
    {
        $shipment = Shipment::factory()->create();
        ShipmentLine::factory()->create(['shipment_id' => $shipment->id]);
        ShipmentCharge::factory()->create(['shipment_id' => $shipment->id]);

        $this->put(route('shipments.update', $shipment), $this->header(['reference' => 'SH-RENAMED', 'source_id' => $shipment->source_id]))->assertRedirect();
        $this->assertSame('SH-RENAMED', $shipment->fresh()->reference);

        $this->delete(route('shipments.destroy', $shipment))->assertRedirect(route('shipments.index'));

        $this->assertSame([0, 0, 0], [Shipment::query()->count(), ShipmentLine::query()->count(), ShipmentCharge::query()->count()]);
        $tables = AuditLog::query()->pluck('table_name')->unique()->sort()->values()->all();
        $this->assertSame(['shipment_charges', 'shipment_lines', 'shipments'], array_values(array_intersect($tables, ['shipment_charges', 'shipment_lines', 'shipments'])));
        $this->assertTrue(AuditLog::query()->where('table_name', 'shipments')->where('action', 'delete')->exists());
    }

    public function test_the_service_refuses_a_line_that_belongs_to_another_shipment(): void
    {
        $shipment = Shipment::factory()->create();
        $foreign = ShipmentLine::factory()->create();

        $this->assertThrowsException(ShipmentException::class, fn () => app(ShipmentService::class)->removeLine($shipment, $foreign), __('landed.exceptions.line_of_another_shipment'));
    }

    public function test_the_list_filters_by_material_currency_and_search_and_keeps_the_state(): void
    {
        $material = TradeMaterial::factory()->create(['trade_name' => 'Filtered material']);
        $wanted = Shipment::factory()->create(['reference' => 'SH-WANTED', 'currency' => 'EGP']);
        ShipmentLine::factory()->create(['shipment_id' => $wanted->id, 'trade_material_id' => $material->id]);
        Shipment::factory()->create(['reference' => 'SH-OTHER', 'currency' => 'EGP']);

        $this->get(route('shipments.index', ['material' => $material->id]))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('Landed/Shipments/Index')->has('list.rows', 1)->where('list.rows.0.reference', 'SH-WANTED'),
        );
        $this->get(route('shipments.index', ['search' => 'OTHER']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.reference', 'SH-OTHER'));
        $this->get(route('shipments.index', ['currency' => 'USD']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 0));
        $this->get(route('shipments.index', ['sort' => 'reference', 'dir' => 'asc']))->assertInertia(fn (Assert $page) => $page->where('list.rows.0.reference', 'SH-OTHER'));
    }

    public function test_the_editor_and_the_cost_json_answer_for_a_shipment(): void
    {
        $shipment = Shipment::factory()->vatDisabled()->create();
        ShipmentLine::factory()->create(['shipment_id' => $shipment->id, 'quantity' => '100', 'unit_price' => '10']);

        $this->get(route('shipments.show', $shipment))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('Landed/Shipments/Show')->has('lines', 1)->has('chargeDefaults')->has('urls.cost'),
        );
        $this->getJson(route('shipments.cost', $shipment))->assertOk()->assertJsonPath('ok', true)->assertJsonPath('lines.0.delivered_unit_cost.value', '10');
    }

    public function test_the_material_price_area_lists_its_shipments_with_the_delivered_cost(): void
    {
        $material = TradeMaterial::factory()->create();
        $shipment = Shipment::factory()->vatDisabled()->create(['reference' => 'SH-MAT']);
        ShipmentLine::factory()->create(['shipment_id' => $shipment->id, 'trade_material_id' => $material->id, 'quantity' => '100', 'unit_price' => '10']);
        ShipmentCharge::factory()->create(['shipment_id' => $shipment->id, 'amount' => '100', 'currency' => 'EGP']);

        $this->getJson(route('shipments.material', $material))->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.reference', 'SH-MAT')
            ->assertJsonPath('rows.0.delivered_unit_cost', '11')
            ->assertJsonPath('href', route('shipments.index', ['material' => $material->id], false));
    }

    public function test_a_role_without_cost_cannot_open_any_shipment_screen(): void
    {
        $shipment = Shipment::factory()->create();
        $production = User::factory()->create(['role' => 'production']);

        $this->actingAs($production)->get(route('shipments.index'))->assertForbidden();
        $this->actingAs($production)->get(route('shipments.show', $shipment))->assertForbidden();
        $this->actingAs($production)->getJson(route('shipments.material', TradeMaterial::factory()->create()))->assertForbidden();
    }
}
