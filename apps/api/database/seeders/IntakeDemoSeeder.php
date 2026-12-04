<?php

namespace Database\Seeders;

use App\Enums\Coa\CoaExtractionStatus;
use App\Models\CoaExtraction;
use App\Models\CoaExtractionEvent;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\SanadSupplier;
use App\Models\Shipment;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo data for the intake screens (S-11), for the e2e specs and the review screenshots. It sits on top of LandedCostDemoSeeder (run it first with
 * the same LANDED_DEMO_CODE): that seeder's complete shipment (delivered 112 / 222 / 332 EGP per kg for A / B / C) and incomplete shipment are linked to
 * Sanad purchases that exist only as the read-only cache rows (invoice numbers INV-<code>-1/2/3):
 * Sanad's `batch_number` is an internal receipt id (BTH-...), never the supplier's lot; the supplier's lot is `supplier_lot_no`. No person has linked
 * anything yet, so a lot match is only "probable" and a line without a supplier lot is "unlinked":
 *  - purchase 1: lines A (supplier lot with an equal confirmed COA: probable), B (supplier lot with an equal COA waiting for review: probable),
 *    C (no supplier lot, a waiting COA of its material that a person can link); the complete shipment;
 *  - purchase 2: line A, the incomplete shipment, no certificate;
 *  - purchase 3: line B, no shipment, a rejected COA with an equal lot.
 * A code that has its purchases already is left alone. Run with `php artisan db:seed --class=IntakeDemoSeeder`.
 */
class IntakeDemoSeeder extends Seeder
{
    private const LOCK_KEY = 'intake-demo-seeder';

    public function run(): void
    {
        $code = (string) (env('LANDED_DEMO_CODE') ?: LandedCostDemoSeeder::DEFAULT_CODE);

        DB::transaction(function () use ($code): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
            $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
            if (SanadPurchaseLine::query()->where('invoice_number', "INV-{$code}-1")->exists()) {
                return;
            }
            $ok = Shipment::query()->where('reference', "SH-{$code}-OK")->firstOrFail();
            $gap = Shipment::query()->where('reference', "SH-{$code}-GAP")->firstOrFail();

            $supplier = SanadSupplier::factory()->create(['tenant_id' => $tenant->id, 'name' => "Intake supplier {$code}"]);
            $products = [];
            $materials = [];
            foreach (['A', 'B', 'C'] as $letter) {
                $materials[$letter] = TradeMaterial::query()->where('trade_name', "Landed {$letter} {$code}")->firstOrFail();
                $products[$letter] = SanadProduct::factory()->create(['tenant_id' => $tenant->id, 'name' => "Sanad {$letter} {$code}"]);
                $materials[$letter]->update(['sanad_product_uuid' => $products[$letter]->uuid]);
            }

            $purchase = fn (int $number, string $date, array $lines): string => $this->purchase($tenant, $supplier, $code, $number, $date, $lines, $products);
            $first = $purchase(1, '2026-03-08', [['A', "L-{$code}-A"], ['B', "L-{$code}-B"], ['C', null]]);
            $second = $purchase(2, '2026-03-05', [['A', "L-{$code}-X"]]);
            $purchase(3, '2026-03-12', [['B', "L-{$code}-Z"]]);
            $ok->update(['sanad_purchase_uuid' => $first]);
            $gap->update(['sanad_purchase_uuid' => $second]);

            $this->certificate($materials['A'], "L-{$code}-A", CoaExtractionStatus::Confirmed);
            $this->certificate($materials['B'], "L-{$code}-B", CoaExtractionStatus::Extracted);
            $this->certificate($materials['B'], "L-{$code}-Z", CoaExtractionStatus::Rejected);
            $this->certificate($materials['C'], "L-{$code}-C", CoaExtractionStatus::Extracted);
        });
    }

    /**
     * @param  list<array{0: string, 1: string|null}>  $lines  Product letter and the supplier's lot number.
     * @param  array<string, SanadProduct>  $products
     */
    private function purchase(Tenant $tenant, SanadSupplier $supplier, string $code, int $number, string $date, array $lines, array $products): string
    {
        $uuid = (string) Str::uuid();
        foreach ($lines as [$letter, $lot]) {
            SanadPurchaseLine::factory()->create([
                'tenant_id' => $tenant->id, 'sanad_purchase_uuid' => $uuid, 'sanad_supplier_uuid' => $supplier->uuid, 'sanad_product_uuid' => $products[$letter]->uuid,
                'purchase_date' => $date, 'invoice_number' => "INV-{$code}-{$number}", 'supplier_lot_no' => $lot, 'batch_number' => 'BTH-'.strtoupper(substr(md5($uuid.$letter), 0, 8)), 'purchase_uom' => 'kg',
            ]);
        }

        return $uuid;
    }

    private function certificate(TradeMaterial $material, string $lot, CoaExtractionStatus $status): void
    {
        $extraction = CoaExtraction::factory()->create(['tenant_id' => $material->tenant_id, 'trade_material_id' => $material->getKey(), 'lot_no' => $lot, 'supplier' => 'Demo supplier', 'file_name' => 'coa-'.Str::slug($lot).'.pdf']);
        CoaExtractionEvent::factory()->create(['coa_extraction_id' => $extraction->getKey(), 'status' => $status]);
    }
}
