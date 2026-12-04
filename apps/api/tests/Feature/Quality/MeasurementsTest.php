<?php

namespace Tests\Feature\Quality;

use App\Enums\Production\ProductionOrderStatus;
use App\Enums\Quality\MeasurementKind;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Models\FormulaCostApproval;
use App\Models\PerformanceMeasurement;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchLine;
use App\Models\User;
use App\Services\Production\BatchActualCostService;
use App\Services\Production\ProductionBatchService;
use App\Services\Production\ProductionOrderService;
use App\Services\Quality\MeasurementService;
use App\Support\Clock\MonotonicClock;
use App\Support\Clock\ScriptedMonotonicClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsProductionFixtures;
use Tests\TestCase;

/**
 * W-03: what the batches did, measured and kept with its source. TEST-FIXTURE numbers, hand-computed.
 * Lines weighed 2162 + 300 + 38 = 2500 g; waste 25 g = 1.000 %; 500 of 500 planned units = 100.000 % (and 480 of 500 = 96.000 %).
 */
class MeasurementsTest extends TestCase
{
    use BuildsProductionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function batch(string $units = '500', ?string $waste = '25'): ProductionBatch
    {
        $version = $this->productionProduct(approveCost: false);
        FormulaCostApproval::factory()->create(['formula_id' => $this->formula->id, 'formula_version_id' => $version->id, 'unit_cost' => '0.08', 'approved_at' => '2026-11-24 09:00:00']);
        $order = app(ProductionOrderService::class)->create($version, $this->orderData());
        $order->forceFill(['status' => ProductionOrderStatus::Approved, 'approved_at' => now()])->save();
        $service = app(ProductionBatchService::class);
        $batch = $service->start($order, 'Operator A', null);
        foreach (['Water' => '2162', 'Surfactant X' => '300', 'Salt' => '38'] as $name => $grams) {
            $line = $batch->lines()->get()->first(fn (ProductionBatchLine $row): bool => $row->tradeMaterial->trade_name === $name);
            $service->weigh($batch, $line, ['actual_quantity' => $grams, 'weighed_by' => 'Operator A']);
        }
        $service->results($batch, ['actual_units' => $units, 'actual_conversion_egp' => '10', 'actual_waste_g' => $waste]);

        return $service->complete($batch->fresh())->refresh();
    }

    private function figure(ProductionBatch $batch, MeasurementKind $kind): PerformanceMeasurement
    {
        return PerformanceMeasurement::query()->where('production_batch_id', $batch->id)->where('kind', $kind)->firstOrFail();
    }

    public function test_closing_a_batch_records_its_waste_and_yield_with_the_source(): void
    {
        $batch = $this->batch();

        $waste = $this->figure($batch, MeasurementKind::BatchWastePct);
        $yield = $this->figure($batch, MeasurementKind::BatchYieldPct);

        $this->assertSame('1.000', (string) $waste->value);
        $this->assertSame('100.000', (string) $yield->value);
        $this->assertSame('batch_record', $waste->source_kind->value);
        $this->assertNull($waste->reason);
    }

    public function test_a_short_run_gives_a_yield_below_100(): void
    {
        $batch = $this->batch(units: '480');

        $this->assertSame('96.000', (string) $this->figure($batch, MeasurementKind::BatchYieldPct)->value);
    }

    public function test_an_unrecorded_waste_is_kept_empty_with_its_reason_never_zero(): void
    {
        $batch = $this->batch(waste: null);

        $waste = $this->figure($batch, MeasurementKind::BatchWastePct);
        $this->assertNull($waste->value);
        $this->assertNotNull($waste->reason);
        $this->assertSame('100.000', (string) $this->figure($batch, MeasurementKind::BatchYieldPct)->value);
    }

    public function test_recording_twice_does_not_duplicate(): void
    {
        $batch = $this->batch();
        app(MeasurementService::class)->recordBatchOutcome($batch, null, true);

        $this->assertSame(1, PerformanceMeasurement::query()->where('production_batch_id', $batch->id)->where('kind', MeasurementKind::BatchWastePct)->count());
    }

    public function test_the_calculation_time_is_the_difference_of_two_injected_readings(): void
    {
        $batch = $this->batch();
        // 1 234 567 ns = 1.234 ms (cut, not rounded, to three decimals by integer arithmetic).
        $this->app->instance(MonotonicClock::class, new ScriptedMonotonicClock([5_000_000_000, 5_001_234_567]));

        app(BatchActualCostService::class)->record($batch, null);

        $time = PerformanceMeasurement::query()->where('production_batch_id', $batch->id)->where('kind', MeasurementKind::BatchCalcMs)->latest('measured_at')->latest('id')->firstOrFail();
        $this->assertSame('1.234', (string) $time->value);
        $this->assertSame('monotonic_clock', $time->source_kind->value);
    }

    public function test_a_measurement_cannot_be_changed_or_deleted(): void
    {
        $measurement = $this->figure($this->batch(), MeasurementKind::BatchWastePct);

        $this->assertThrowsException(ImmutableRecordException::class, fn () => $measurement->update(['value' => '0']));
        $this->assertThrowsException(ImmutableRecordException::class, fn () => $measurement->delete());
        $this->assertDatabaseRefuses(fn () => PerformanceMeasurement::query()->whereKey($measurement->id)->update(['value' => '0']));
    }

    public function test_the_backfill_covers_a_closed_batch_that_has_no_figures(): void
    {
        $batch = $this->batch();
        DB::statement('ALTER TABLE performance_measurements DISABLE TRIGGER USER');
        PerformanceMeasurement::query()->where('production_batch_id', $batch->id)->delete();
        DB::statement('ALTER TABLE performance_measurements ENABLE TRIGGER USER');

        $this->artisan('measurements:backfill-batches')->assertSuccessful();

        $this->assertSame('1.000', (string) $this->figure($batch, MeasurementKind::BatchWastePct)->value);
        $this->assertTrue($this->figure($batch, MeasurementKind::BatchWastePct)->context['backfilled']);
    }

    public function test_the_cost_pages_are_forbidden_to_the_production_role_but_batches_are_open(): void
    {
        $this->batch();
        $production = User::factory()->create(['role' => 'production']);

        $this->actingAs($production)->get(route('measurements.optimizer'))->assertForbidden();
        $this->actingAs($production)->get(route('measurements.batches'))->assertOk();
        $this->actingAs($production)->get(route('measurements.timing'))->assertOk();
        $this->actingAs($production)->get(route('measurements.index'))->assertRedirect(route('measurements.batches'));
    }

    public function test_the_owner_sees_the_batch_figures_on_the_page(): void
    {
        $this->batch();
        $props = $this->pageProps($this->actingAs(User::factory()->create(['role' => 'owner']))->get(route('measurements.batches'))->assertOk());

        $this->assertStringContainsString('1.000', json_encode($props));
    }
}
