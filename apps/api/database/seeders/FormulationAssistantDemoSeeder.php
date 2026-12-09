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
 * tier profile whose only constraint is TEST-FIXTURE: active matter at least 10 %. The owner has not decided real tier profiles (J-02): the shipped
 * self-reviewed shampoo/economy profile gets the fixture floor, or one is created when none is loaded. Idempotent.
 */
class FormulationAssistantDemoSeeder extends Seeder
{
    public const CODE = 'P07-E2E';

    public function run(EnsureDefaultTenantAction $tenants): void
    {
        $tenant = $tenants();

        if (! Formula::query()->where('code', self::CODE)->exists()) {
            Formula::query()->create([
                'tenant_id' => $tenant->getKey(), 'code' => self::CODE, 'name' => 'Demo assistant shampoo', 'product_type' => 'shampoo',
                'tier' => ProductTier::Economy, 'tax_mode' => TaxMode::Disabled,
            ]);
        }

        $existing = TierProfile::query()->where('tenant_id', $tenant->getKey())->where('product_type', 'shampoo')->where('tier', ProductTier::Economy)->first();

        if ($existing !== null) {
            // J-02 ships a self-reviewed shampoo/economy profile (one per tenant, product type and tier): the fixture adds only its active-matter floor to it.
            $profile = $existing->profile;
            $profile['constraints']['totalActiveMinPct'] = '10';
            $existing->update(['profile' => $profile]);

            return;
        }

        TierProfile::factory()->create([
            'tenant_id' => $tenant->getKey(), 'product_type' => 'shampoo', 'tier' => ProductTier::Economy,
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
