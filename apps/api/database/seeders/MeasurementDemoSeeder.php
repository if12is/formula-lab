<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Enums\ProductTier;
use App\Enums\TradeMaterialStatus;
use App\Models\Formula;
use App\Models\Price;
use App\Models\PropertyValue;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TierProfile;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaVersionService;
use App\Services\Tiers\OptimizedVersionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the optimizer measurements (W-03), for the e2e specs and the review screenshots. TEST-FIXTURE numbers, hand-computable: water 1 EGP/kg
 * (0 % active) and a surfactant at 100 EGP/kg (50 % active), both L2. The formula starts at 30 % surfactant + 70 % water = 30.7 EGP/kg; the optimizer, asked
 * for active matter >= 10 %, saves 20 % surfactant + 80 % water = 20.8 EGP/kg as a new draft, so the saved measurement is 30.7 before and 20.8 after.
 * Every name carries MEASUREMENT_DEMO_CODE (default DEMO-MEAS); a code that exists is left alone, so a spec asks for a fresh one.
 * Run with `php artisan db:seed --class=MeasurementDemoSeeder`.
 */
class MeasurementDemoSeeder extends Seeder
{
    public const DEFAULT_CODE = 'DEMO-MEAS';

    private const LOCK_KEY = 'measurement-demo-seeder';

    public function run(FormulaVersionService $versions, OptimizedVersionService $optimized): void
    {
        $code = (string) (env('MEASUREMENT_DEMO_CODE') ?: self::DEFAULT_CODE);

        DB::transaction(function () use ($code, $versions, $optimized): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
            $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
            if (Formula::query()->where('tenant_id', $tenant->id)->where('code', $code)->exists()) {
                return;
            }

            $source = Source::factory()->create(['title' => "Price sheet {$code}"]);
            $make = function (string $name, string $price, string $active) use ($tenant, $code, $source): TradeMaterial {
                $material = TradeMaterial::factory()->create(['tenant_id' => $tenant->id, 'trade_name' => "{$name} {$code}", 'status' => TradeMaterialStatus::Active, 'substance_id' => null]);
                Price::factory()->create(['trade_material_id' => $material->id, 'amount' => $price, 'currency' => 'EGP', 'quoted_on' => now()->subDays(10)->toDateString(), 'source_id' => $source->id, 'confidence' => Confidence::L2SupplierTds]);
                PropertyValue::factory()->create([
                    'entity_type' => 'trade_material', 'entity_id' => $material->id, 'property' => 'active_matter', 'value' => $active, 'unit' => '%w/w',
                    'source_id' => $source->id, 'confidence' => Confidence::L2SupplierTds, 'valid_from' => now()->subDays(10)->toDateString(),
                ]);

                return $material;
            };
            $water = $make('Water', '1', '0');
            $surfactant = $make('Surfactant', '100', '50');

            $formula = Formula::query()->create(['tenant_id' => $tenant->id, 'code' => $code, 'name' => "Measured shampoo {$code}", 'product_type' => "demo_meas_{$code}", 'tier' => ProductTier::Economy]);
            $versions->createVersion($formula, [
                ['trade_material_id' => $surfactant->id, 'percent_ww' => '30'],
                ['trade_material_id' => $water->id, 'percent_ww' => '70'],
            ], null);
            TierProfile::factory()->create([
                'tenant_id' => $tenant->id, 'product_type' => $formula->product_type, 'tier' => ProductTier::Economy, 'source_id' => $source->id,
                'profile' => ['targetRetailPrice' => ['per' => 'kg', 'value' => null], 'constraints' => [
                    'totalActiveMinPct' => '10', 'totalActiveMaxPct' => null, 'maxCostEGPperKg' => null,
                    'functionBounds' => [], 'requiredMaterials' => [], 'forbiddenMaterials' => [], 'materialBounds' => [], 'measuredRequirements' => [],
                ]],
            ]);
            $optimized->saveDraft($formula, ProductTier::Economy, ['qs_material_id' => $water->id]);
        });
    }
}
