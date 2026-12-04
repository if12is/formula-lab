<?php

namespace Database\Seeders;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\ProductTier;
use App\Enums\TaxMode;
use App\Models\Formula;
use App\Models\Source;
use App\Models\TierProfile;
use Illuminate\Database\Seeder;

/**
 * Demo data for the formulation assistant (P-07), on top of TiersDemoSeeder's materials: a shampoo product P07-E2E with no tax, and an economy shampoo
 * tier profile whose only constraint is TEST-FIXTURE: active matter at least 10 %. The owner has not decided real tier profiles (J-02), so the app
 * ships none. Idempotent.
 */
class FormulationAssistantDemoSeeder extends Seeder
{
    public const CODE = 'P07-E2E';

    public function run(EnsureDefaultTenantAction $tenants): void
    {
        if (Formula::query()->where('code', self::CODE)->exists()) {
            return;
        }

        $tenant = $tenants();
        $formula = Formula::query()->create([
            'tenant_id' => $tenant->getKey(), 'code' => self::CODE, 'name' => 'Demo assistant shampoo', 'product_type' => 'shampoo',
            'tier' => ProductTier::Economy, 'tax_mode' => TaxMode::Disabled,
        ]);

        TierProfile::factory()->create([
            'tenant_id' => $formula->tenant_id, 'product_type' => 'shampoo', 'tier' => ProductTier::Economy,
            'source_id' => Source::factory()->create(['title' => 'Demo tier decision (test fixture)'])->id,
            'profile' => [
                'targetRetailPrice' => ['per' => 'kg', 'value' => null],
                'constraints' => [
                    'totalActiveMinPct' => '10', 'totalActiveMaxPct' => null, 'maxCostEGPperKg' => null,
                    'functionBounds' => [], 'requiredMaterials' => [], 'forbiddenMaterials' => [], 'materialBounds' => [], 'measuredRequirements' => [],
                ],
            ],
        ]);
    }
}
