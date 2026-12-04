<?php

namespace Database\Seeders;

use App\Actions\Compliance\PublishRuleSetAction;
use App\Enums\Confidence;
use App\Enums\FormulaStatus;
use App\Enums\TradeMaterialStatus;
use App\Models\ComplianceRule;
use App\Models\Formula;
use App\Models\MaterialComposition;
use App\Models\Price;
use App\Models\PropertyValue;
use App\Models\RuleSet;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaVersionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo data for the core journey spec (T-05: formula, tier, compliance, batch, print), for the Playwright run and the review screenshots. Every
 * row carries CORE_JOURNEY_CODE (default DEMO-CJ), so a spec seeds a fresh code of its own and shares nothing with any other spec: its own
 * materials, sources, product type, published rule set and formula. FICTIONAL, hand-computable TEST-FIXTURE numbers, not data about any real product:
 *
 *  - surfactant 130 EGP/kg, dearer than TiersDemoSeeder's 110 and its +10 % scenario (121) on purpose so the optimizer of the tiers specs never prefers it (50 % active matter; composition TEST-0001 2 %, a labelled surfactant 48 %, water 50 %), water 2 EGP/kg, above TiersDemoSeeder's 1 so it never ties with that spec's filler (0 % active);
 *  - approved version 1: 25 % surfactant + 75 % water = 32.5 + 1.5 = 34.00 EGP/kg; TEST-0001 in the product = 25 % x 2 % = 0.5 %;
 *  - a published rule set for its own product type: TEST-0001 at most 0.5 % w/w (a fictional rule for the screens, like ComplianceDemoSeeder's).
 *
 * No tier profile is created: the spec types it. A code that exists is left alone. Run with `php artisan db:seed --class=CoreJourneyDemoSeeder`.
 */
class CoreJourneyDemoSeeder extends Seeder
{
    public const DEFAULT_CODE = 'DEMO-CJ';

    private const LOCK_KEY = 'core-journey-demo-seeder';

    public function run(FormulaVersionService $versions, PublishRuleSetAction $publish): void
    {
        $code = (string) (env('CORE_JOURNEY_CODE') ?: self::DEFAULT_CODE);
        $this->call(TaxRegimeSeeder::class);

        DB::transaction(function () use ($code, $versions, $publish): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);

            $tenant = Tenant::query()->firstOrCreate(['name' => config('formula.default_tenant_name')]);
            if (Formula::query()->where('tenant_id', $tenant->id)->where('code', $code)->exists()) {
                return;
            }

            $productType = 'cj_'.Str::slug($code, '_');
            $sheet = Source::factory()->create(['kind' => 'supplier_tds', 'title' => "Journey supplier sheet {$code}", 'retrieved_at' => '2026-11-02']);
            Source::factory()->create(['kind' => 'reference', 'title' => "Journey tier sheet {$code}", 'retrieved_at' => '2026-11-10']);
            $standard = Source::factory()->create(['kind' => 'standard', 'title' => "Journey test standard {$code}", 'retrieved_at' => '2026-02-01']);
            $coa = Source::factory()->create(['kind' => 'coa', 'title' => "Journey composition certificate {$code}", 'retrieved_at' => '2026-03-01']);

            $surfactant = $this->material($tenant, "Journey Surfactant {$code}", 'Surfactant', '130', '50', $sheet, $coa, [['TEST-0001', 'TEST INGREDIENT', '2'], ['68585-34-2', 'SODIUM LAURETH SULFATE', '48'], ['7732-18-5', 'AQUA', '50']]);
            $water = $this->material($tenant, "Journey Water {$code}", 'Solvent', '2', '0', $sheet, $coa, [['7732-18-5', 'AQUA', '100']]);

            $ruleSet = RuleSet::query()->create(['code' => "cj-{$code}", 'version' => '1.0.0', 'name' => "Journey: limit of a test substance {$code}", 'scope_notes' => 'A fictional rule for the screens.', 'status' => 'draft']);
            ComplianceRule::query()->create([
                'rule_set_id' => $ruleSet->getKey(), 'position' => 1, 'active' => true, 'message' => 'TEST-0001 must stay at or below its limit',
                'rule' => [
                    'id' => 'journey-test-0001-max', 'version' => '1.0.0', 'scope' => ['productTypes' => [$productType]], 'target' => ['substanceCas' => 'TEST-0001'],
                    'operator' => '<=', 'limit' => '0.5', 'unit' => '%w/w',
                    'source' => ['sourceId' => $standard->getKey(), 'title' => $standard->title, 'ref' => 'Journey clause 1'], 'messageKey' => 'compliance.rule.custom',
                ],
            ]);
            $publish($ruleSet);

            $formula = Formula::factory()->create(['tenant_id' => $tenant->id, 'code' => $code, 'name' => "Journey shampoo {$code}", 'product_type' => $productType]);
            $version = $versions->createVersion($formula, [
                ['trade_material_id' => $surfactant->id, 'percent_ww' => '25'],
                ['trade_material_id' => $water->id, 'percent_ww' => '75'],
            ], null);
            $version->refresh()->update(['status' => FormulaStatus::Approved]);
        });
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $components  [cas, inci, % w/w]
     */
    private function material(Tenant $tenant, string $name, string $function, string $price, string $active, Source $sheet, Source $coa, array $components): TradeMaterial
    {
        $material = TradeMaterial::factory()->mixture()->create([
            'tenant_id' => $tenant->id, 'trade_name' => $name, 'function' => $function, 'status' => TradeMaterialStatus::Active, 'composition_complete' => true,
            'sanad_product_uuid' => (string) Str::uuid(),
        ]);
        Price::factory()->create(['trade_material_id' => $material->id, 'amount' => $price, 'currency' => 'EGP', 'quoted_on' => '2026-11-02', 'source_id' => $sheet->id, 'confidence' => Confidence::L2SupplierTds]);
        PropertyValue::factory()->create([
            'entity_type' => 'trade_material', 'entity_id' => $material->id, 'property' => 'active_matter', 'value' => $active, 'unit' => '%w/w',
            'source_id' => $sheet->id, 'confidence' => Confidence::L2SupplierTds, 'valid_from' => '2026-11-02',
        ]);
        foreach ($components as [$cas, $inci, $pct]) {
            MaterialComposition::factory()->create(['trade_material_id' => $material->id, 'cas' => $cas, 'inci' => $inci, 'pct_ww' => $pct, 'source_id' => $coa->id, 'confidence' => Confidence::L1CoaBatch, 'valid_from' => '2026-03-01']);
        }

        return $material;
    }
}
