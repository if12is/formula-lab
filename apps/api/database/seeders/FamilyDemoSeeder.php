<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Enums\TradeMaterialStatus;
use App\Models\MaterialComposition;
use App\Models\Source;
use App\Models\TradeMaterial;
use Illuminate\Database\Seeder;

/**
 * Demo and e2e only: the registry and the template library, plus six clearly fictional materials (one per role of the dish liquid
 * template) so a template can be filled in a browser. Each holds one fictional pure substance (CAS "FAMDEMO-n") so the compliance check can decide
 * (an unknown composition blocks the use, owner decision 18); no price: they stand for nothing real.
 * Safe to run again. Run with `php artisan db:seed --class=FamilyDemoSeeder`.
 */
class FamilyDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProductFamilySeeder::class);

        $source = Source::query()->firstOrCreate(
            ['title' => 'Family demo composition (fixture, not real)'],
            ['kind' => 'coa', 'retrieved_at' => '2026-03-01'],
        );

        foreach (['Water', 'Anionic base', 'Salt', 'Acid', 'Preservative', 'Perfume'] as $index => $name) {
            $material = TradeMaterial::query()->firstOrCreate(
                ['trade_name' => "Family demo {$name}"],
                ['function' => $name, 'status' => TradeMaterialStatus::Active, 'composition_complete' => true, 'is_mixture' => false],
            );

            if (! $material->compositions()->exists()) {
                MaterialComposition::query()->create([
                    'trade_material_id' => $material->getKey(), 'cas' => 'FAMDEMO-'.($index + 1), 'inci' => strtoupper($name), 'pct_ww' => '100',
                    'source_id' => $source->getKey(), 'confidence' => Confidence::L1CoaBatch, 'valid_from' => '2026-03-01',
                ]);
                $material->update(['composition_complete' => true]);
            }
        }
    }
}
