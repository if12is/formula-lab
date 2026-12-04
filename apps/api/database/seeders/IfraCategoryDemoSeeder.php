<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Enums\TradeMaterialStatus;
use App\Models\Formula;
use App\Models\IfraCertificate;
use App\Models\ProductFamily;
use App\Models\PropertyValue;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaVersionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the IFRA category screen (L-09): a fragrance oil whose certificate gives a limit for category "5a" (typed in lower case on
 * purpose) and for 10A, and one formula in each kind of family the IFRA guidance can settle (named, inferred with a disagreeing registry,
 * unmapped). The oil is 2 % of each formula. FICTIONAL figures for the screens: nothing here is a regulatory limit. Safe to run again.
 * Run with `php artisan db:seed --class=IfraCategoryDemoSeeder`.
 */
class IfraCategoryDemoSeeder extends Seeder
{
    /** Limits of the demo certificate, as typed on it. */
    public const LIMITS = ['5a' => '2', '10A' => '10'];

    public const FORMULAS = [
        'L09-LOTION' => 'lotion',
        'L09-GLASS' => 'glass_cleaner',
        'L09-SUNSCREEN' => 'sunscreen',
    ];

    private const LOCK_KEY = 'ifra-category-demo-seeder';

    public function run(FormulaVersionService $versions): void
    {
        $this->call(ReferenceComplianceDemoSeeder::class);

        DB::transaction(function () use ($versions): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);

            if (Formula::query()->where('code', 'L09-LOTION')->exists()) {
                return;
            }

            $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
            $coa = Source::factory()->create(['kind' => 'coa', 'title' => 'L09 demo certificate', 'retrieved_at' => '2026-03-01']);
            $oil = TradeMaterial::factory()->create(['trade_name' => 'Zz L09 Fragrance Oil', 'function' => 'Fragrance', 'status' => TradeMaterialStatus::Active, 'substance_id' => null, 'is_fragrance' => true]);
            $water = TradeMaterial::factory()->create(['trade_name' => 'Zz L09 Water', 'function' => 'Solvent', 'status' => TradeMaterialStatus::Active, 'substance_id' => null]);
            $certificate = IfraCertificate::factory()->create(['trade_material_id' => $oil->getKey(), 'certificate_number' => 'L09-CERT-1', 'ifra_amendment' => 'Demo amendment', 'issuer' => 'Demo lab', 'issued_on' => '2026-03-01', 'source_id' => $coa->getKey(), 'confidence' => Confidence::L1CoaBatch]);

            foreach (self::LIMITS as $category => $limit) {
                PropertyValue::factory()->create(['entity_type' => 'trade_material', 'entity_id' => $oil->getKey(), 'property' => 'ifra_limit', 'category' => $category, 'value' => $limit, 'unit' => '%w/w', 'source_id' => $coa->getKey(), 'confidence' => Confidence::L1CoaBatch, 'valid_from' => '2026-03-01', 'ifra_certificate_id' => $certificate->getKey()]);
            }

            foreach (self::FORMULAS as $code => $familyCode) {
                $family = ProductFamily::query()->where('code', $familyCode)->firstOrFail();
                $formula = Formula::query()->create(['tenant_id' => $tenant->getKey(), 'code' => $code, 'name' => "IFRA category demo ({$familyCode})", 'product_type' => $family->code, 'product_family_id' => $family->getKey()]);
                $versions->createVersion($formula, [
                    ['trade_material_id' => $oil->getKey(), 'percent_ww' => '2'],
                    ['trade_material_id' => $water->getKey(), 'percent_ww' => null, 'is_qs' => true],
                ], null);
            }
        });
    }
}
