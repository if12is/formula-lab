<?php

namespace Database\Seeders;

use App\Enums\Production\BatchLineKind;
use App\Enums\Sanad\SanadItemKind;
use App\Models\PackagingBom;
use App\Models\PackagingBomLine;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchLine;
use App\Models\ProductionOrder;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo data for the actual purchase prices (G-06) and the observed reject % (H-04), for the e2e specs and the review screenshots.
 * TEST-FIXTURE numbers, hand-computable and the same as the engine tests: 2 drums of 25 kg at 1287.50 (5 Oct) + 100 kg at 56.00 (10 Nov)
 * = 8175 EGP for 150 kg = 54.5 EGP/kg; a cancelled purchase that must not count; one material whose unit has no declared conversion, one
 * with no purchase yet; a packaging BOM whose bottle took 1020 + 510 pieces for 1000 + 500 usable = 1.961 % against a typed 3 %.
 * Every name carries PURCHASE_DEMO_CODE (default DEMO-PUR); a code that exists is left alone, so a spec asks for a fresh one.
 * Run with `php artisan db:seed --class=PurchasePriceDemoSeeder`.
 */
class PurchasePriceDemoSeeder extends Seeder
{
    public const DEFAULT_CODE = 'DEMO-PUR';

    private const LOCK_KEY = 'purchase-price-demo-seeder';

    public function run(): void
    {
        $code = (string) (env('PURCHASE_DEMO_CODE') ?: self::DEFAULT_CODE);

        DB::transaction(function () use ($code): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
            $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
            if (TradeMaterial::query()->where('trade_name', "Purchased glycerin {$code}")->exists()) {
                return;
            }

            $chem = $this->supplier($tenant, "Chem Co {$code}");
            $pack = $this->supplier($tenant, "Drum Trading {$code}");

            $priced = $this->material($tenant, "Purchased glycerin {$code}", 'كجم', [['uom_name' => 'جركن 25 كجم', 'conversion_factor' => '25.000000']]);
            $this->line($tenant, $priced, $chem, ['purchase_date' => '2026-10-05', 'purchase_uom' => 'جركن 25 كجم', 'quantity' => '2', 'base_quantity' => '50', 'received_quantity' => '2', 'unit_cost' => '1287.50', 'invoice_number' => "PUR-{$code}-1"]);
            $this->line($tenant, $priced, $pack, ['purchase_date' => '2026-11-10', 'purchase_uom' => 'كجم', 'quantity' => '100', 'base_quantity' => '100', 'received_quantity' => '100', 'unit_cost' => '56.00', 'invoice_number' => "PUR-{$code}-2"]);
            $this->line($tenant, $priced, $pack, ['purchase_date' => '2026-11-12', 'purchase_status' => 'cancelled', 'purchase_uom' => 'كجم', 'quantity' => '9', 'base_quantity' => '9', 'received_quantity' => null, 'unit_cost' => '1.00', 'invoice_number' => "PUR-{$code}-3"]);

            $gap = $this->material($tenant, "Purchased no conversion {$code}", 'كجم', []);
            $this->line($tenant, $gap, $chem, ['purchase_date' => '2026-11-10', 'purchase_uom' => 'كرتونة', 'quantity' => '4', 'base_quantity' => '20', 'received_quantity' => '4', 'unit_cost' => '300.00', 'invoice_number' => "PUR-{$code}-4"]);

            $this->material($tenant, "Purchased none yet {$code}", 'كجم', []);

            $this->packagingBom($tenant, $code);
        });
    }

    private function supplier(Tenant $tenant, string $name): SanadSupplier
    {
        return SanadSupplier::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
    }

    /** @param  list<array<string, string>>  $units */
    private function material(Tenant $tenant, string $name, string $uom, array $units): TradeMaterial
    {
        $product = SanadProduct::factory()->create(['tenant_id' => $tenant->id, 'name' => $name, 'item_kind' => SanadItemKind::RawMaterial, 'uom' => $uom, 'units' => $units]);

        return TradeMaterial::factory()->active()->create(['tenant_id' => $tenant->id, 'trade_name' => $name, 'substance_id' => null, 'sanad_product_uuid' => $product->uuid]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function line(Tenant $tenant, TradeMaterial $material, SanadSupplier $supplier, array $attributes): void
    {
        SanadPurchaseLine::factory()->create($attributes + [
            'sanad_uuid' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'sanad_purchase_uuid' => (string) Str::uuid(),
            'sanad_supplier_uuid' => $supplier->uuid,
            'sanad_product_uuid' => $material->sanad_product_uuid,
            'discount_amount' => '0.00',
            'tax_rate' => '14.00',
        ]);
    }

    private function packagingBom(Tenant $tenant, string $code): void
    {
        $bottle = TradeMaterial::factory()->packaging()->create(['tenant_id' => $tenant->id, 'trade_name' => "Reject bottle {$code}"]);
        $bom = PackagingBom::factory()->create(['tenant_id' => $tenant->id, 'name' => "Reject BOM {$code}", 'sku_code' => "REJ-{$code}"]);
        PackagingBomLine::factory()->for($bom, 'bom')->sourced('2', '1', '3')->create(['tenant_id' => $tenant->id, 'trade_material_id' => $bottle->id]);

        foreach ([['1000', '1000', '1020'], ['500', '500', '510']] as $index => [$planned, $made, $consumed]) {
            $order = ProductionOrder::factory()->approved()->create(['units_count' => $planned, 'code' => "PO-{$code}-".($index + 1), 'batch_number' => "B-{$code}-".($index + 1)]);
            $batch = ProductionBatch::factory()->create(['production_order_id' => $order->id, 'actual_units' => $made]);
            ProductionBatchLine::factory()->create([
                'production_batch_id' => $batch->id, 'kind' => BatchLineKind::Packaging, 'trade_material_id' => $bottle->id, 'uom' => 'unit',
                'planned_quantity' => $planned, 'weigh_quantity' => $planned, 'actual_quantity' => $consumed,
            ]);
            $batch->update(['status' => 'completed', 'completed_at' => '2026-11-25 16:00:00']);
        }
    }
}
