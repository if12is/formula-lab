<?php

namespace Tests\Feature\Packaging;

use App\Enums\Production\BatchLineKind;
use App\Models\PackagingBom;
use App\Models\PackagingBomLine;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchLine;
use App\Models\ProductionOrder;
use App\Models\TradeMaterial;
use App\Services\Packaging\PackagingRejectObservedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * H-04: the reject % of a packaging component as finished production batches show it. TEST-FIXTURE counts, exact by hand:
 * batch 1 took 1020 bottles for 1000 units (plan 1000 for 1000), batch 2 took 510 for 500 units (plan 500 for 500):
 * (1530 - 1500) / 1530 x 100 = 1.961 %.
 */
class PackagingRejectObservedTest extends TestCase
{
    use RefreshDatabase;

    private TradeMaterial $bottle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bottle = TradeMaterial::factory()->packaging()->create(['trade_name' => 'Bottle 500 ml']);
    }

    /** @param  array<string, mixed>  $line */
    private function batch(?string $unitsPlanned, ?string $unitsMade, string $planned, ?string $consumed, bool $completed = true, array $line = []): ProductionBatchLine
    {
        $order = ProductionOrder::factory()->approved()->create(['units_count' => $unitsPlanned]);
        $batch = ProductionBatch::factory()->create(['production_order_id' => $order->id, 'actual_units' => $unitsMade]);

        $created = ProductionBatchLine::factory()->create($line + ['production_batch_id' => $batch->id, 'kind' => BatchLineKind::Packaging, 'trade_material_id' => $this->bottle->id, 'uom' => 'unit', 'planned_quantity' => $planned, 'weigh_quantity' => $planned, 'actual_quantity' => $consumed]);
        // A completed batch is closed: its lines go in first.
        if ($completed) {
            $batch->update(['status' => 'completed', 'completed_at' => '2026-11-25 16:00:00']);
        }

        return $created;
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        return app(PackagingRejectObservedService::class)->reports([$this->bottle->id])[$this->bottle->id];
    }

    public function test_two_completed_batches_give_the_weighted_reject_percent_with_its_tree(): void
    {
        $this->batch('1000', '1000', '1000', '1020');
        $this->batch('500', '500', '500', '510');

        $report = $this->report();

        $this->assertTrue($report['ok']);
        $this->assertSame('1.961', $report['displayPct']);
        $this->assertSame(['1530', '1500', '2'], [$report['totals']['consumed'], $report['totals']['usable'], $report['totals']['batches']]);
        $this->assertSame('%w/w', $report['value']['unit']);
        $this->assertSame('L1_coa_batch', $report['value']['confidence']);
        $this->assertSame('2026-11-25', $report['value']['validFrom']);
        $this->assertNotEmpty($report['trace']['inputs']);
    }

    public function test_usable_follows_the_units_actually_made(): void
    {
        $this->batch('1000', '800', '1000', '840');

        $this->assertSame('4.762', $this->report()['displayPct']);
    }

    public function test_an_open_batch_a_line_with_no_consumed_count_or_an_order_with_no_unit_count_is_not_an_observation(): void
    {
        $this->batch('1000', '1000', '1000', '1020', completed: false);
        $this->batch('1000', '1000', '1000', null);

        $report = $this->report();
        $this->assertFalse($report['ok']);
        $this->assertSame('reject.no_observations', $report['missing'][0]['reason']);

        $this->batch(null, '1000', '1000', '1020');
        $report = $this->report();
        $this->assertFalse($report['ok']);
        $this->assertSame(['reject.figures_missing'], array_column($report['observations'], 'reason'));
    }

    public function test_a_raw_material_line_of_the_same_batch_never_counts(): void
    {
        $line = $this->batch('1000', '1000', '1000', '1020', completed: false);
        ProductionBatchLine::factory()->create(['production_batch_id' => $line->production_batch_id, 'line_no' => 2, 'kind' => BatchLineKind::RawMaterial, 'trade_material_id' => $this->bottle->id, 'actual_quantity' => '5000']);
        $line->batch->update(['status' => 'completed', 'completed_at' => '2026-11-25 16:00:00']);

        $this->assertSame('1020', $this->report()['totals']['consumed']);
    }

    public function test_the_bom_screen_shows_the_observed_percent_beside_the_typed_one_and_says_when_it_has_none(): void
    {
        $bom = PackagingBom::factory()->create();
        $typed = PackagingBomLine::factory()->for($bom, 'bom')->sourced('2', '1', '3')->create(['trade_material_id' => $this->bottle->id]);
        $other = PackagingBomLine::factory()->for($bom, 'bom')->create();
        $this->batch('1000', '1000', '1000', '1020');

        $this->get('/packaging/boms/'.$bom->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.id', $typed->id)
            ->where('lines.0.reject_pct', '3')
            ->where('lines.0.observed_reject.ok', true)
            ->where('lines.0.observed_reject.pct', '1.961')
            ->where('lines.1.id', $other->id)
            ->where('lines.1.observed_reject.ok', false)
            ->where('lines.1.observed_reject.missing.0.reason', 'reject.no_observations'));
    }
}
