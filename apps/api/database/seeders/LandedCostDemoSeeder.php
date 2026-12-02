<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Enums\FormulaStatus;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Enums\ProductTier;
use App\Enums\SourceKind;
use App\Enums\TradeMaterialStatus;
use App\Models\Formula;
use App\Models\Price;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaVersionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the landed-cost overlay (G-07, G-08), for the e2e specs and the review screenshots. TEST-FIXTURE numbers, hand-computable:
 * material A 1000 kg x 2 USD, B 500 kg x 4 USD, C 500 kg x 6 USD at a typed rate of 50 EGP per USD; freight 4000 EGP by weight and duty
 * 700 USD by value; input VAT switched off. Delivered per kg: A 112, B 222, C 332 EGP. The formula is 60 % A + 40 % B with stored price quotes
 * of 10 and 25 EGP/kg (16 EGP per kg on the quotes, 156 on the delivered cost: 0.6 x 112 + 0.4 x 222).
 * A second shipment is incomplete on purpose: its USD rate is looked up in the table on a date that has none. Every name carries
 * LANDED_DEMO_CODE (default DEMO-LANDED); a code that exists is left alone, so a spec asks for a fresh one.
 * Run with `php artisan db:seed --class=LandedCostDemoSeeder`.
 */
class LandedCostDemoSeeder extends Seeder
{
    public const DEFAULT_CODE = 'DEMO-LANDED';

    private const LOCK_KEY = 'landed-cost-demo-seeder';

    public function run(FormulaVersionService $versions): void
    {
        $code = (string) (env('LANDED_DEMO_CODE') ?: self::DEFAULT_CODE);

        DB::transaction(function () use ($code, $versions): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
            $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
            if (Shipment::query()->where('reference', "SH-{$code}-OK")->exists()) {
                return;
            }

            $invoice = Source::factory()->create(['kind' => SourceKind::SupplierInvoice->value, 'title' => "Proforma invoice {$code}", 'retrieved_at' => '2026-03-10']);
            $rateDocument = Source::factory()->create(['kind' => SourceKind::Reference->value, 'title' => "Customs rate sheet {$code}", 'retrieved_at' => '2026-03-10']);
            $materials = [];
            foreach (['A' => ['1000', '2', '10'], 'B' => ['500', '4', '25'], 'C' => ['500', '6', null]] as $letter => [, , $quoted]) {
                $materials[$letter] = TradeMaterial::factory()->create(['tenant_id' => $tenant->id, 'trade_name' => "Landed {$letter} {$code}", 'status' => TradeMaterialStatus::Active, 'substance_id' => null]);
                if ($quoted !== null) {
                    Price::factory()->create(['trade_material_id' => $materials[$letter]->id, 'amount' => $quoted, 'quoted_on' => '2026-03-01', 'source_id' => $invoice->id, 'confidence' => Confidence::L2SupplierTds]);
                }
            }

            $shipment = Shipment::factory()->manualRate('USD', '50', '2026-03-10')->vatDisabled()->create([
                'tenant_id' => $tenant->id, 'reference' => "SH-{$code}-OK", 'supplier_name' => "Demo supplier {$code}", 'shipment_date' => '2026-03-10',
                'source_id' => $invoice->id, 'fx_source_id' => $rateDocument->id, 'fx_confidence' => Confidence::L3Standard,
            ]);
            $position = 0;
            foreach (['A' => ['1000', '2'], 'B' => ['500', '4'], 'C' => ['500', '6']] as $letter => [$quantity, $price]) {
                ShipmentLine::factory()->create(['tenant_id' => $tenant->id, 'shipment_id' => $shipment->id, 'trade_material_id' => $materials[$letter]->id, 'quantity' => $quantity, 'unit_price' => $price, 'position' => $position++]);
            }
            ShipmentCharge::factory()->create(['tenant_id' => $tenant->id, 'shipment_id' => $shipment->id, 'type' => ChargeType::Freight, 'amount' => '4000', 'currency' => 'EGP', 'allocation_basis' => AllocationBasis::Weight, 'position' => 0]);
            ShipmentCharge::factory()->create(['tenant_id' => $tenant->id, 'shipment_id' => $shipment->id, 'type' => ChargeType::Duty, 'amount' => '700', 'currency' => 'USD', 'allocation_basis' => AllocationBasis::Value, 'position' => 1]);

            $incomplete = Shipment::factory()->vatDisabled()->create([
                'tenant_id' => $tenant->id, 'reference' => "SH-{$code}-GAP", 'currency' => 'USD', 'fx_mode' => Shipment::FX_TABLE, 'shipment_date' => '2000-01-01', 'source_id' => $invoice->id,
            ]);
            ShipmentLine::factory()->create(['tenant_id' => $tenant->id, 'shipment_id' => $incomplete->id, 'trade_material_id' => $materials['A']->id, 'quantity' => '100', 'unit_price' => '2']);

            $formula = Formula::factory()->create(['tenant_id' => $tenant->id, 'code' => "LC-{$code}", 'name' => "Landed costed product {$code}", 'product_type' => 'shampoo', 'tier' => ProductTier::Mid]);
            $versions->createVersion($formula, [
                ['trade_material_id' => $materials['A']->id, 'percent_ww' => '60', 'phase' => 'A'],
                ['trade_material_id' => $materials['B']->id, 'percent_ww' => '40', 'phase' => 'B'],
            ], null)->update(['status' => FormulaStatus::Approved]);
        });
    }
}
