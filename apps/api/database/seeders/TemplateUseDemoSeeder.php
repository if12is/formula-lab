<?php

namespace Database\Seeders;

use App\Actions\Compliance\PublishRuleSetAction;
use App\Enums\Confidence;
use App\Enums\TradeMaterialStatus;
use App\Models\ComplianceRule;
use App\Models\MaterialComposition;
use App\Models\RuleSet;
use App\Models\Source;
use App\Models\TradeMaterial;
use Illuminate\Database\Seeder;

/**
 * Demo and e2e only (K-09): the two materials that make using a template stop. One has no composition (the compliance check cannot decide:
 * UNKNOWN blocks the use, owner decision 18) and one holds a FICTIONAL substance (CAS "K09-BAN-1") that a published demo rule set limits to
 * 0.5 % for the dish liquid family (FAIL blocks the use). Nothing here is regulatory data. Safe to run again.
 * Run with `php artisan db:seed --class=TemplateUseDemoSeeder` (after FamilyDemoSeeder).
 */
class TemplateUseDemoSeeder extends Seeder
{
    public const RULE_SET_CODE = 'k09-demo-limit';

    public function run(PublishRuleSetAction $publish): void
    {
        TradeMaterial::query()->firstOrCreate(
            ['trade_name' => 'K09 Unknown water'],
            ['function' => 'Water', 'status' => TradeMaterialStatus::Active, 'composition_complete' => false, 'is_mixture' => false],
        );

        if (RuleSet::query()->where('code', self::RULE_SET_CODE)->exists()) {
            return;
        }

        $standard = Source::query()->create(['kind' => 'standard', 'title' => 'K09 demo test standard (fixture, not real)', 'retrieved_at' => '2026-02-01']);
        $coa = Source::query()->create(['kind' => 'coa', 'title' => 'K09 demo composition (fixture, not real)', 'retrieved_at' => '2026-03-01']);

        $ruleSet = RuleSet::query()->create(['code' => self::RULE_SET_CODE, 'version' => '1.0.0', 'name' => 'K09 demo: limit of a test substance', 'scope_notes' => 'A fictional rule for the template-use screens.', 'status' => 'draft']);
        ComplianceRule::query()->create([
            'rule_set_id' => $ruleSet->getKey(),
            'position' => 1,
            'active' => true,
            'message' => 'K09-BAN-1 must stay at or below its limit',
            'rule' => [
                'id' => 'k09-ban-1-max',
                'version' => '1.0.0',
                'scope' => ['productTypes' => ['dish_liquid']],
                'target' => ['substanceCas' => 'K09-BAN-1'],
                'operator' => '<=',
                'limit' => '0.5',
                'unit' => '%w/w',
                'source' => ['sourceId' => $standard->getKey(), 'title' => $standard->title, 'ref' => 'K09 demo clause'],
                'messageKey' => 'compliance.rule.custom',
            ],
        ]);
        $publish($ruleSet);

        $salt = TradeMaterial::query()->create(['trade_name' => 'K09 Limited salt', 'function' => 'Salt', 'status' => TradeMaterialStatus::Active, 'composition_complete' => true, 'is_mixture' => false]);
        MaterialComposition::query()->create([
            'trade_material_id' => $salt->getKey(), 'cas' => 'K09-BAN-1', 'inci' => 'K09 TEST SUBSTANCE', 'pct_ww' => '100',
            'source_id' => $coa->getKey(), 'confidence' => Confidence::L1CoaBatch, 'valid_from' => '2026-03-01',
        ]);
    }
}
