<?php

namespace Tests\Feature\DataQa;

use App\Enums\DataQa\DataQaDecisionKind;
use App\Exceptions\Domain\DataQaException;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Models\AuditLog;
use App\Models\DataQaDecision;
use App\Models\DataQaFinding;
use App\Models\MaterialComposition;
use App\Models\Price;
use App\Models\PropertyValue;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\User;
use App\Services\DataQa\DataQaDecisionService;
use App\Services\DataQa\DataQaScanService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDataQaFixtures;
use Tests\TestCase;

/** P-06: accept applies the fix through the existing services and records who, when and why; reject changes no data; both are append-only. */
class DataQaDecisionTest extends TestCase
{
    use BuildsDataQaFixtures, RefreshDatabase;

    private function finding(): DataQaFinding
    {
        app(DataQaScanService::class)->scan();

        return DataQaFinding::query()->firstOrFail();
    }

    public function test_accepting_removes_the_sap_value_through_the_property_service_and_records_who_when_and_why(): void
    {
        $user = User::factory()->create();
        $material = $this->qaMaterial();
        $sap = $this->qaSapOutsideRange($material);
        $finding = $this->finding();

        $decision = app(DataQaDecisionService::class)->accept($finding, 'The COA of this lot says 190', $user->getKey());

        $this->assertNull(PropertyValue::query()->find($sap->getKey()));
        $this->assertSame(DataQaDecisionKind::Accept, $decision->decision);
        $this->assertSame($user->getKey(), $decision->user_id);
        $this->assertSame('The COA of this lot says 190', $decision->reason);
        $this->assertNotNull($decision->occurred_at);
        $this->assertSame('remove_property_value', $decision->applied['kind']);
        $this->assertSame('205', $decision->applied['value']);
        $this->assertSame('sap_outside_range', $decision->check);
        $this->assertSame('205', $decision->snapshot['facts']['value']);
        // The change went through the audited model, so the audit trail keeps the removed value.
        $this->assertTrue(AuditLog::query()->where('table_name', 'property_values')->where('record_id', $sap->getKey())->where('action', 'delete')->exists());
        // The finding shows as handled: nothing is detected any more.
        $this->assertNotNull($finding->fresh()->resolved_at);
    }

    public function test_rejecting_records_the_reason_and_leaves_every_value_as_it_was(): void
    {
        $material = $this->qaMaterial();
        $sap = $this->qaSapOutsideRange($material);
        $finding = $this->finding();

        $decision = app(DataQaDecisionService::class)->reject($finding, 'Soap-grade oil: the Codex range does not apply', null);

        $this->assertSame(DataQaDecisionKind::Reject, $decision->decision);
        $this->assertNull($decision->applied);
        $this->assertNotNull(PropertyValue::query()->find($sap->getKey()));
        $this->assertNull($finding->fresh()->resolved_at);
    }

    public function test_marking_a_composition_incomplete_changes_the_flag_and_no_percentage(): void
    {
        $material = $this->qaMaterial();
        $material->update(['composition_complete' => true]);
        $a = $this->qaComponent($material, '70');
        $b = $this->qaComponent($material, '29.9');
        $finding = $this->finding();

        app(DataQaDecisionService::class)->accept($finding, 'The list is partial', null);

        $this->assertFalse((bool) $material->fresh()->composition_complete);
        $this->assertSame(['70', '29.9'], MaterialComposition::query()->whereIn('id', [$a->getKey(), $b->getKey()])->orderBy('created_at')->orderBy('id')->get()->map(fn ($row) => (string) (float) $row->pct_ww)->all());
    }

    public function test_accepting_a_finding_with_no_proposed_fix_acknowledges_it_and_changes_nothing(): void
    {
        $material = $this->qaMaterial();
        $this->qaComponent($material, '60.5');
        $this->qaComponent($material, '40');
        $finding = $this->finding();
        $this->assertNull($finding->fix);

        $decision = app(DataQaDecisionService::class)->accept($finding, 'Seen, will re-enter the components', null);

        $this->assertNull($decision->applied);
        $this->assertSame(2, MaterialComposition::query()->count());
    }

    public function test_a_finding_is_decided_once(): void
    {
        $material = $this->qaMaterial();
        $this->qaSapOutsideRange($material);
        $finding = $this->finding();
        $service = app(DataQaDecisionService::class);
        $service->reject($finding, 'first', null);

        $this->expectException(DataQaException::class);
        $service->accept($finding, 'second', null);
    }

    public function test_a_finding_the_data_no_longer_shows_is_stale_and_nothing_is_decided(): void
    {
        $material = $this->qaMaterial();
        $sap = $this->qaSapOutsideRange($material);
        $finding = $this->finding();
        PropertyValue::query()->whereKey($sap->getKey())->update(['value' => '190']);

        try {
            app(DataQaDecisionService::class)->accept($finding, 'x', null);
            $this->fail('A stale finding must not be decided.');
        } catch (DataQaException) {
            $this->assertSame(0, DataQaDecision::query()->count());
            $this->assertNotNull($finding->fresh()->resolved_at);
        }
    }

    public function test_a_changed_value_is_a_new_finding_with_its_own_decision(): void
    {
        $material = $this->qaMaterial();
        $sap = $this->qaSapOutsideRange($material);
        $service = app(DataQaDecisionService::class);
        $service->reject($this->finding(), 'keep 205', null);

        // The same value after the rejection is not shown again as open... a different value is a different finding.
        PropertyValue::query()->whereKey($sap->getKey())->update(['value' => '210']);
        app(DataQaScanService::class)->scan();

        $this->assertSame(2, DataQaFinding::query()->count());
        $this->assertSame(1, DataQaFinding::query()->whereNull('resolved_at')->count());
    }

    public function test_decisions_are_append_only_in_the_model_and_in_the_database(): void
    {
        $material = $this->qaMaterial();
        $this->qaSapOutsideRange($material);
        $decision = app(DataQaDecisionService::class)->reject($this->finding(), 'keep', null);

        try {
            $decision->update(['reason' => 'edited']);
            $this->fail('A decision must not be editable.');
        } catch (ImmutableRecordException) {
            $this->assertSame('keep', $decision->fresh()->reason);
        }

        $this->expectException(QueryException::class);
        DB::table('data_qa_decisions')->where('id', $decision->getKey())->delete();
    }

    public function test_a_price_slip_accepted_removes_the_quote_through_the_price_service(): void
    {
        config(['data_qa.unit_slip_tolerance_pct' => '5']);
        $material = $this->qaMaterial();
        $price = $this->qaPrice($material, '50000');
        $product = SanadProduct::factory()->create(['uom' => 'كجم', 'units' => []]);
        $material->update(['sanad_product_uuid' => $product->uuid]);
        SanadPurchaseLine::factory()->create([
            'tenant_id' => $product->tenant_id, 'sanad_product_uuid' => $product->uuid, 'purchase_date' => '2026-11-10', 'purchase_status' => 'received',
            'purchase_uom' => 'كجم', 'quantity' => '2', 'base_quantity' => '2', 'received_quantity' => '2', 'unit_cost' => '50', 'discount_amount' => '0.00',
        ]);

        $decision = app(DataQaDecisionService::class)->accept($this->finding(), 'The quote was typed per ton', null);

        $this->assertNull(Price::query()->find($price->getKey()));
        $this->assertSame('remove_price', $decision->applied['kind']);
    }
}
