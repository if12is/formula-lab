<?php

namespace Database\Seeders;

use App\Enums\FormulaStatus;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Enums\Production\ProductionOrderStatus;
use App\Enums\TradeMaterialStatus;
use App\Models\Formula;
use App\Models\FormulaCostApproval;
use App\Models\FormulaVersion;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchLine;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaVersionService;
use App\Services\Production\ProductionBatchService;
use App\Services\Production\ProductionOrderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo data for the actual batch cost (Q-06), for the e2e specs and the review screenshots. TEST-FIXTURE numbers, hand-computable, the same as
 * BatchActualCostTest, with dates relative to today so the look-back window always contains them. A formula of 12 % surfactant, 1.5 % salt and
 * water q.s., approved at 80 / 10 / 2 EGP per kg (0.08 per unit x 500 = 40):
 *   surfactant 100 kg @ 80 + 100 kg @ 90 bought = 85 EGP/kg; salt from a complete shipment 100 kg @ 10 + 200 freight = 12 EGP/kg delivered;
 *   water 100 kg @ 2. Batch 1 (2.5 kg weighed 2162 / 300 / 38 g, conversion 10): 25.5 + 0.456 + 4.324 + 10 = 40.28, +0.28 (+0.7 %) over the calculated 40.
 *   Batch 2 started before the cost was approved and before any purchase: every line is a named gap and there is no total.
 * Every name carries BATCH_COST_DEMO_CODE (default DEMO-BCOST); a code that exists is left alone, so a spec asks for a fresh one.
 * Run with `php artisan db:seed --class=BatchCostDemoSeeder`.
 */
class BatchCostDemoSeeder extends Seeder
{
    public const DEFAULT_CODE = 'DEMO-BCOST';

    private const LOCK_KEY = 'batch-cost-demo-seeder';

    public function run(FormulaVersionService $versions, ProductionOrderService $orders, ProductionBatchService $batches): void
    {
        $code = (string) (env('BATCH_COST_DEMO_CODE') ?: self::DEFAULT_CODE);

        DB::transaction(function () use ($code, $versions, $orders, $batches): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
            $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
            if (Formula::query()->where('tenant_id', $tenant->id)->where('code', $code)->exists()) {
                return;
            }

            $source = Source::factory()->create(['title' => "Cost sheet {$code}"]);
            $make = function (string $name) use ($tenant, $code): TradeMaterial {
                $material = TradeMaterial::factory()->create([
                    'tenant_id' => $tenant->id, 'trade_name' => "{$name} {$code}", 'status' => TradeMaterialStatus::Active, 'substance_id' => null, 'sanad_product_uuid' => (string) Str::uuid(),
                ]);
                SanadProduct::factory()->create(['tenant_id' => $tenant->id, 'uuid' => $material->sanad_product_uuid, 'uom' => 'كجم', 'units' => []]);

                return $material;
            };
            $surfactant = $make('Surfactant');
            $salt = $make('Salt');
            $water = $make('Water');

            $formula = Formula::factory()->create(['tenant_id' => $tenant->id, 'code' => $code, 'name' => "Batch cost shampoo {$code}", 'product_type' => 'shampoo']);
            $version = $versions->createVersion($formula, [
                ['trade_material_id' => $surfactant->id, 'percent_ww' => '12'],
                ['trade_material_id' => $salt->id, 'percent_ww' => '1.5'],
                ['trade_material_id' => $water->id, 'percent_ww' => null, 'is_qs' => true],
            ], null);
            $version->refresh()->update(['status' => FormulaStatus::Approved]);
            FormulaCostApproval::factory()->create([
                'formula_id' => $formula->id, 'formula_version_id' => $version->id, 'unit_cost' => '0.08', 'approved_at' => now()->subDays(20),
                'material_prices' => [
                    $surfactant->id => ['egp_per_kg' => '80', 'quote_id' => 'q1', 'confidence' => 'L2_supplier_tds'],
                    $salt->id => ['egp_per_kg' => '10', 'quote_id' => 'q2', 'confidence' => 'L2_supplier_tds'],
                    $water->id => ['egp_per_kg' => '2', 'quote_id' => 'q3', 'confidence' => 'L2_supplier_tds'],
                ],
            ]);

            $this->bought($surfactant, '100', '80', now()->subDays(30)->toDateString());
            $this->bought($surfactant, '100', '90', now()->subDays(10)->toDateString());
            $this->bought($water, '100', '2', now()->subDays(5)->toDateString());
            $shipment = Shipment::factory()->vatDisabled()->create(['reference' => "SH-{$code}", 'shipment_date' => now()->subDays(8)->toDateString(), 'source_id' => $source->id, 'currency' => 'EGP']);
            ShipmentLine::factory()->create(['shipment_id' => $shipment->id, 'trade_material_id' => $salt->id, 'quantity' => '100', 'unit' => 'kg', 'unit_price' => '10']);
            ShipmentCharge::factory()->create(['shipment_id' => $shipment->id, 'type' => ChargeType::Freight, 'amount' => '200', 'currency' => 'EGP', 'allocation_basis' => AllocationBasis::Weight]);

            foreach ([null, 60] as $daysBack) {
                $batch = $this->batch($orders, $batches, $version->refresh(), $daysBack);
                foreach (["Surfactant {$code}" => '300', "Salt {$code}" => '38', "Water {$code}" => '2162'] as $name => $grams) {
                    $line = $batch->lines()->get()->first(fn (ProductionBatchLine $row): bool => $row->tradeMaterial->trade_name === $name);
                    $batches->weigh($batch, $line, ['actual_quantity' => $grams, 'weighed_by' => 'Demo Operator']);
                }
                $batches->results($batch, ['actual_units' => '500', 'actual_conversion_egp' => '10', 'conversion_note' => 'Demo conversion sheet']);
                $batches->complete($batch->fresh());
            }
        });
    }

    private function batch(ProductionOrderService $orders, ProductionBatchService $batches, FormulaVersion $version, ?int $startedDaysAgo): ProductionBatch
    {
        $order = $orders->create($version, [
            'batch_size' => '2.5', 'batch_unit' => 'kg', 'scale_resolution_g' => '1', 'units_count' => '500',
            'planned_on' => now()->toDateString(), 'expiry_date' => now()->addYears(2)->toDateString(), 'packaging' => [],
        ]);
        $order->forceFill(['status' => ProductionOrderStatus::Approved, 'approved_at' => now()])->save();
        $batch = $batches->start($order, 'Demo Operator', null);
        if ($startedDaysAgo !== null) {
            $batch->forceFill(['started_at' => now()->subDays($startedDaysAgo)])->save();
        }

        return $batch->refresh();
    }

    private function bought(TradeMaterial $material, string $kg, string $unitCost, string $date): void
    {
        SanadPurchaseLine::factory()->create([
            'tenant_id' => $material->tenant_id, 'sanad_uuid' => (string) Str::uuid(), 'sanad_purchase_uuid' => (string) Str::uuid(), 'sanad_product_uuid' => $material->sanad_product_uuid,
            'purchase_date' => $date, 'purchase_status' => 'received', 'purchase_uom' => 'كجم', 'quantity' => $kg, 'base_quantity' => $kg, 'received_quantity' => $kg,
            'unit_cost' => $unitCost, 'discount_amount' => '0.00',
        ]);
    }
}
