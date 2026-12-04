<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Models\ProductFamily;
use App\Models\Source;
use App\Models\StartingFormula;
use Illuminate\Database\Seeder;

/**
 * TEST FIXTURE for the e2e run only (never called by DatabaseSeeder): no source published a weight-basis starting formula, so
 * "Use as starting point" has nothing real to start from. This one is arithmetic (33.3 + 33.3 + 33.4 = 100), is named a test
 * fixture on every screen, and is not a recommendation or a citation. Idempotent.
 */
class StartingFormulaFixtureSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(StartingPointSeeder::class);

        $source = Source::query()->firstOrCreate(
            ['title' => 'E2E TEST FIXTURE - not a citation'],
            ['kind' => 'document', 'url' => null, 'retrieved_at' => '2026-12-04'],
        );

        StartingFormula::query()->updateOrCreate(['code' => 'e2e_fixture_dish'], [
            'product_family_id' => ProductFamily::query()->where('code', 'dish_liquid')->value('id'),
            'name_ar' => 'تركيبة اختبار e2e (ليست توصية)',
            'name_en' => 'E2E test fixture formula (not a recommendation)',
            'basis' => 'ww',
            'importable' => true,
            'not_importable_reason' => null,
            'lines' => [
                ['role' => 'anionic_surfactant', 'materialClass' => null, 'percent' => '33.3', 'qs' => false],
                ['role' => 'water', 'materialClass' => null, 'percent' => '33.3', 'qs' => false],
                ['role' => 'electrolyte', 'materialClass' => null, 'percent' => '33.4', 'qs' => false],
            ],
            'extra_lines' => [],
            'total_pct' => '100.00000',
            'source_id' => $source->id,
            'confidence' => Confidence::L5Reference,
            'locator' => 'test fixture',
            'quote' => 'test fixture',
            'note' => null,
            'status' => 'suggestion',
            'retrieved_on' => '2026-12-04',
        ]);

        StartingFormula::query()->updateOrCreate(['code' => 'e2e_fixture_shampoo'], [
            'product_family_id' => ProductFamily::query()->where('code', 'shampoo')->value('id'),
            'name_ar' => 'تركيبة شامبو اختبار e2e (ليست توصية)',
            'name_en' => 'E2E test fixture shampoo formula (not a recommendation)',
            'basis' => 'ww',
            'importable' => true,
            'not_importable_reason' => null,
            'lines' => [
                ['role' => 'water', 'materialClass' => null, 'percent' => '99.5', 'qs' => false],
                ['role' => 'preservative', 'materialClass' => null, 'percent' => '0.5', 'qs' => false],
            ],
            'extra_lines' => [],
            'total_pct' => '100.00000',
            'source_id' => $source->id,
            'confidence' => Confidence::L5Reference,
            'locator' => 'test fixture',
            'quote' => 'test fixture',
            'note' => null,
            'status' => 'suggestion',
            'retrieved_on' => '2026-12-04',
        ]);
    }
}
