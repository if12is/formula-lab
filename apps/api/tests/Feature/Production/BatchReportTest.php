<?php

namespace Tests\Feature\Production;

use App\Enums\Confidence;
use App\Enums\ExportKind;
use App\Enums\Production\ProductionOrderStatus;
use App\Enums\Role;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Exceptions\Domain\ProductionException;
use App\Models\BatchReport;
use App\Models\ExportLog;
use App\Models\Price;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchCheck;
use App\Models\ProductionBatchLine;
use App\Models\Source;
use App\Models\User;
use App\Services\Production\BatchReportService;
use App\Services\Production\ProductionBatchService;
use App\Services\Production\ProductionOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsProductionFixtures;
use Tests\TestCase;

/**
 * F-12: the signed report of a closed batch, through the real engine. TEST-FIXTURE numbers, hand-computed.
 * Formula: surfactant 12 %, salt 1.5 %, water q.s. 86.5 %; quotes 80 / 10 / 2 EGP per kg.
 *   material cost per kg = 0.12 x 80 + 0.015 x 10 + 0.865 x 2 = 9.60 + 0.15 + 1.73 = 11.48 EGP/kg
 *   batch of 2.5 kg, 0 % planned waste: 300 g + 37.5 g + 2162.5 g = 2500 g; with a measured density of 1.25 g/mL the net volume is 2 L = 2000 mL.
 *   with 20 % planned waste: gross 2.5 / 0.8 = 3.125 kg and cost per net kg = 11.48 / 0.8 = 14.35.
 */
class BatchReportTest extends TestCase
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

    private function quote(string $name, string $amount): void
    {
        $material = ['Surfactant X' => $this->surfactant, 'Salt' => $this->salt, 'Water' => $this->water][$name];
        Price::factory()->create(['trade_material_id' => $material->id, 'amount' => $amount, 'source_id' => Source::factory()->create()->id, 'confidence' => Confidence::L2SupplierTds, 'quoted_on' => '2026-11-01']);
    }

    private function batch(bool $close = true, string $waste = '0', ?string $density = '1.25', bool $prices = true): ProductionBatch
    {
        $version = $this->productionProduct(approveCost: false);
        if ($prices) {
            $this->quote('Surfactant X', '80');
            $this->quote('Salt', '10');
            $this->quote('Water', '2');
        }
        $order = app(ProductionOrderService::class)->create($version, $this->orderData());
        $order->forceFill(['status' => ProductionOrderStatus::Approved, 'approved_at' => now()])->save();
        $service = app(ProductionBatchService::class);
        $batch = $service->start($order, 'Operator A', $waste);
        foreach (['Water' => '2162', 'Surfactant X' => '300', 'Salt' => '38'] as $name => $grams) {
            $line = $batch->lines()->get()->first(fn (ProductionBatchLine $row): bool => $row->tradeMaterial->trade_name === $name);
            $service->weigh($batch, $line, ['actual_quantity' => $grams, 'weighed_by' => 'Operator A']);
        }
        $service->results($batch, ['actual_units' => '500', 'actual_conversion_egp' => '10']);
        if ($density !== null) {
            ProductionBatchCheck::factory()->create(['production_batch_id' => $batch->id, 'step_no' => 9, 'check_no' => 9, 'property' => 'density', 'value' => $density, 'unit' => 'g/mL', 'measured_at' => '2026-11-25 11:00:00']);
        }

        return $close ? $service->complete($batch->fresh())->refresh() : $batch->refresh();
    }

    /** @param  array<string, mixed>  $report */
    private function value(array $report, string $block, string $key): string
    {
        return collect($report[$block])->firstWhere('key', $key)['display'];
    }

    public function test_a_closed_batch_gets_a_signed_report_with_the_hand_computed_figures(): void
    {
        $batch = $this->batch();

        $row = app(BatchReportService::class)->issue($batch, User::factory()->owner()->create(), false);

        $report = $row->report;
        $this->assertFalse($row->draft);
        $this->assertSame($report['reportHash'], $row->report_hash);
        $this->assertSame('11.48', $this->value($report, 'cost', 'cost.materialPerKg'));
        $this->assertSame('2500.0', $report['formula']['totalMassDisplay']);
        $this->assertSame(['300.0', '37.5', '2162.5'], array_column($report['formula']['lines'], 'massDisplay'));
        $this->assertSame('2000', $this->value($report, 'batch', 'batch.netVolume'));
        $this->assertSame($batch->formula_hash, $report['header']['formulaVersionHash']);
        $this->assertSame('0.1.0', $report['header']['engineVersion']);
        $this->assertSame($row->dataset_version, $report['header']['datasetVersion']);
        $this->assertSame(64, strlen($row->report_hash));
    }

    public function test_planned_waste_grosses_the_batch_up_and_costs_the_net_kilogram(): void
    {
        $row = app(BatchReportService::class)->issue($this->batch(waste: '20'), null, false);

        $this->assertSame('14.35', $this->value($row->report, 'cost', 'cost.perKg'));
        $this->assertSame('3125.0', $row->report['formula']['totalMassDisplay']);
    }

    public function test_the_same_batch_issued_twice_is_one_stored_document_with_one_hash(): void
    {
        $batch = $this->batch();
        $service = app(BatchReportService::class);

        $first = $service->issue($batch, null, false);
        $second = $service->issue($batch->fresh(), User::factory()->owner()->create(), false);

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, BatchReport::query()->count());
    }

    public function test_a_changed_price_makes_a_new_document_and_the_earlier_one_stays_on_record(): void
    {
        $batch = $this->batch();
        $service = app(BatchReportService::class);
        $first = $service->issue($batch, null, false);

        Price::factory()->create(['trade_material_id' => $this->surfactant->id, 'amount' => '81', 'source_id' => Source::factory()->create()->id, 'confidence' => Confidence::L2SupplierTds, 'quoted_on' => '2026-11-20']);
        $second = $service->issue($batch->fresh(), null, false);

        $this->assertNotSame($first->report_hash, $second->report_hash);
        $this->assertSame(2, BatchReport::query()->count());
        $this->assertSame('11.60', $this->value($second->report, 'cost', 'cost.materialPerKg'));
    }

    public function test_a_report_with_gaps_is_refused_with_the_gap_named_unless_a_draft_is_asked_for(): void
    {
        $batch = $this->batch(density: null);

        try {
            app(BatchReportService::class)->issue($batch, null, false);
            $this->fail('A report without a density must be refused.');
        } catch (ProductionException $exception) {
            $this->assertStringContainsString(__('engine.density.required_for_conversion'), $exception->getMessage());
        }
        $this->assertSame(0, BatchReport::query()->count());

        $draft = app(BatchReportService::class)->issue($batch, null, true);

        $this->assertTrue($draft->draft);
        $this->assertContains('productDensity', array_column($draft->report['missing'], 'property'));
        $this->assertSame('2500.0', $draft->report['formula']['totalMassDisplay']);
    }

    public function test_a_missing_price_is_a_gap_never_a_zero(): void
    {
        $batch = $this->batch(prices: false);

        $draft = app(BatchReportService::class)->issue($batch, null, true);

        $this->assertTrue($draft->draft);
        $this->assertNotEmpty($draft->report['missing']);
        $this->assertNull(collect($draft->report['cost'])->firstWhere('key', 'cost.materialPerKg'));
    }

    public function test_an_open_batch_has_no_report(): void
    {
        $batch = $this->batch(close: false);

        $this->expectException(ProductionException::class);
        app(BatchReportService::class)->issue($batch, null, false);
    }

    public function test_verification_recomputes_the_hash_and_detects_a_change_of_the_stored_inputs(): void
    {
        $row = app(BatchReportService::class)->issue($this->batch(), null, false);

        $page = app(BatchReportService::class)->forPage($row);
        $this->assertTrue($page['check']['verified']);
        $this->assertSame($row->report_hash, $page['check']['recomputedHash']);
        $this->assertSame($row->report_hash, $page['check']['bodyHash']);

        // A copy whose request was edited (a price) no longer re-computes to the signed hash.
        $tampered = $row->replicate();
        $request = $row->request;
        $request['quotes'] = json_decode((string) json_encode($request['quotes']), true);
        $firstMaterial = array_key_first($request['quotes']);
        $request['quotes'][$firstMaterial][0]['value'] = '1.00';
        $tampered->request = $request;
        $this->assertFalse(app(BatchReportService::class)->forPage($tampered)['check']['verified']);
    }

    public function test_a_stored_report_cannot_be_edited_or_deleted(): void
    {
        $row = app(BatchReportService::class)->issue($this->batch(), null, false);

        $this->assertThrowsException(ImmutableRecordException::class, fn () => $row->update(['draft' => true]));
        $this->assertThrowsException(ImmutableRecordException::class, fn () => $row->delete());
        $this->assertDatabaseRefuses(fn () => BatchReport::query()->whereKey($row->getKey())->toBase()->update(['draft' => true]));
    }

    public function test_the_report_screen_shows_the_document_verifies_it_and_is_logged_when_printed(): void
    {
        $row = app(BatchReportService::class)->issue($this->batch(), User::factory()->owner()->create(), false);

        $response = $this->get(route('production.batch-reports.show', $row));

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->component('Production/BatchReports/Show')
            ->where('check.verified', true)
            ->where('report.reportHash', $row->report_hash)
            ->where('document.hash', $row->report_hash)
            ->where('document.kind', 'batch_report')
            ->where('document.watermark', 'approved'));

        $this->postJson(route('exports.store'), ['kind' => 'batch_report', 'subject_id' => $row->getKey()])->assertCreated();
        $log = ExportLog::query()->where('kind', ExportKind::BatchReport)->sole();
        $this->assertSame($row->report_hash, $log->content_hash);
    }

    public function test_a_hash_read_off_a_printed_copy_opens_its_report_and_an_unknown_one_says_so(): void
    {
        $row = app(BatchReportService::class)->issue($this->batch(), null, false);

        $this->get(route('production.batch-reports.verify', ['hash' => strtoupper($row->report_hash)]))->assertRedirect(route('production.batch-reports.show', $row));
        $this->from('/production/orders')->get(route('production.batch-reports.verify', ['hash' => str_repeat('a', 64)]))->assertRedirect('/production/orders')->assertSessionHas('error');
        $this->get(route('production.batch-reports.verify', ['hash' => 'xyz']))->assertSessionHasErrors('hash');
    }

    public function test_the_batch_page_issues_the_report_and_lists_it(): void
    {
        $batch = $this->batch();

        $this->post(route('production.batches.report.store', $batch))->assertRedirect();
        $row = BatchReport::query()->sole();
        $this->get(route('production.batches.show', $batch))->assertInertia(fn ($page) => $page
            ->where('batch_report.can_issue', true)
            ->where('batch_report.issued.0.hash', $row->report_hash));
    }

    public function test_a_role_without_the_recipe_or_the_costs_cannot_issue_or_open_the_report(): void
    {
        $row = app(BatchReportService::class)->issue($this->batch(), null, false);

        foreach ([Role::Production, Role::Accountant] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create());
            $this->get(route('production.batch-reports.show', $row))->assertForbidden();
            $this->post(route('production.batches.report.store', $row->batch))->assertForbidden();
            $this->get(route('production.batches.show', $row->batch))->assertInertia(fn ($page) => $page->missing('batch_report'));
        }
    }
}
