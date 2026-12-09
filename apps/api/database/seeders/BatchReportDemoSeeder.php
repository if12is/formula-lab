<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Enums\FormulaStatus;
use App\Enums\Production\ProductionOrderStatus;
use App\Enums\TradeMaterialStatus;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\Price;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchCheck;
use App\Models\ProductionBatchLine;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaVersionService;
use App\Services\Production\ProductionBatchService;
use App\Services\Production\ProductionOrderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the signed batch report (F-12), for the e2e specs and the review screenshots. TEST-FIXTURE numbers, hand-computable, the same as
 * BatchReportTest: a formula of 12 % surfactant, 1.5 % salt and water q.s. (86.5 %) quoted at 80 / 10 / 2 EGP per kg, so the material cost is
 * 0.12 x 80 + 0.015 x 10 + 0.865 x 2 = 11.48 EGP/kg. Two closed 2.5 kg batches with 0 % planned waste (2500 g): the first has a measured density
 * of 1.25 g/mL (a complete report); the second has none, so its report can only be issued as a flagged draft naming the density.
 * Every name carries BATCH_REPORT_DEMO_CODE (default DEMO-BREPORT); a code that exists is left alone, so a spec asks for a fresh one.
 * Run with `php artisan db:seed --class=BatchReportDemoSeeder`.
 */
class BatchReportDemoSeeder extends Seeder
{
    public const DEFAULT_CODE = 'DEMO-BREPORT';

    private const LOCK_KEY = 'batch-report-demo-seeder';

    public function run(FormulaVersionService $versions, ProductionOrderService $orders, ProductionBatchService $batches): void
    {
        $code = (string) (env('BATCH_REPORT_DEMO_CODE') ?: self::DEFAULT_CODE);

        DB::transaction(function () use ($code, $versions, $orders, $batches): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
            $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
            if (Formula::query()->where('tenant_id', $tenant->id)->where('code', $code)->exists()) {
                return;
            }

            $source = Source::factory()->create(['title' => "Quote sheet {$code}"]);
            $make = function (string $name, string $price) use ($tenant, $code, $source): TradeMaterial {
                $material = TradeMaterial::factory()->create(['tenant_id' => $tenant->id, 'trade_name' => "{$name} {$code}", 'status' => TradeMaterialStatus::Active, 'substance_id' => null]);
                Price::factory()->create(['trade_material_id' => $material->id, 'amount' => $price, 'source_id' => $source->id, 'confidence' => Confidence::L2SupplierTds, 'quoted_on' => now()->subDays(10)->toDateString()]);

                return $material;
            };
            $surfactant = $make('Surfactant', '80');
            $salt = $make('Salt', '10');
            $water = $make('Water', '2');

            $formula = Formula::factory()->create(['tenant_id' => $tenant->id, 'code' => $code, 'name' => "Batch report shampoo {$code}", 'product_type' => 'shampoo']);
            $version = $versions->createVersion($formula, [
                ['trade_material_id' => $surfactant->id, 'percent_ww' => '12'],
                ['trade_material_id' => $salt->id, 'percent_ww' => '1.5'],
                ['trade_material_id' => $water->id, 'percent_ww' => null, 'is_qs' => true],
            ], null);
            $version->refresh()->update(['status' => FormulaStatus::Approved]);

            foreach ([true, false] as $withDensity) {
                $batch = $this->batch($orders, $batches, $version->refresh());
                foreach (["Surfactant {$code}" => '300', "Salt {$code}" => '38', "Water {$code}" => '2162'] as $name => $grams) {
                    $line = $batch->lines()->get()->first(fn (ProductionBatchLine $row): bool => $row->tradeMaterial->trade_name === $name);
                    $batches->weigh($batch, $line, ['actual_quantity' => $grams, 'weighed_by' => 'Demo Operator']);
                }
                $batches->results($batch, ['actual_units' => '500', 'actual_conversion_egp' => '10']);
                if ($withDensity) {
                    ProductionBatchCheck::factory()->create(['production_batch_id' => $batch->id, 'step_no' => 9, 'check_no' => 9, 'property' => 'density', 'value' => '1.25', 'unit' => 'g/mL', 'measured_at' => now()]);
                }
                $batches->complete($batch->fresh());
            }
        });
    }

    private function batch(ProductionOrderService $orders, ProductionBatchService $batches, FormulaVersion $version): ProductionBatch
    {
        $order = $orders->create($version, [
            'batch_size' => '2.5', 'batch_unit' => 'kg', 'scale_resolution_g' => '1', 'units_count' => '500',
            'planned_on' => now()->toDateString(), 'expiry_date' => now()->addYears(2)->toDateString(), 'packaging' => [],
        ]);
        $order->forceFill(['status' => ProductionOrderStatus::Approved, 'approved_at' => now()])->save();

        return $batches->start($order, 'Demo Operator', '0')->refresh();
    }
}
