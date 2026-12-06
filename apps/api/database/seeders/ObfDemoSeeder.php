<?php

namespace Database\Seeders;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\ObfProduct;
use App\Models\ObfProductIngredient;
use App\Models\ReferenceImport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo and e2e only (E-09): clearly SYNTHETIC Open Beauty Facts products sold in Egypt with their ingredient order, so the tab can be walked without the real
 * dump (world.openbeautyfacts.org could not be reached). Fictional names, barcodes (SYN-DEMO-*) and ingredient lists; they stand for nothing real. Safe to
 * run again. Run with `php artisan db:seed --class=ObfDemoSeeder`.
 */
class ObfDemoSeeder extends Seeder
{
    private const VERSION = 'SYNTHETIC DEMO';

    public function run(): void
    {
        // Several e2e workers seed at once: the lock makes the second one wait, then see the rows and stop.
        DB::transaction(function (): void {
            DB::statement('select pg_advisory_xact_lock(7009)');

            if (! ReferenceImport::query()->where('dataset', ReferenceDataset::ObfProducts)->where('document_version', self::VERSION)->exists()) {
                $this->seed();
            }
        });
    }

    private function seed(): void
    {
        $import = ReferenceImport::factory()->create([
            'dataset' => ReferenceDataset::ObfProducts, 'document_version' => self::VERSION, 'file_name' => 'synthetic-obf-demo.jsonl', 'rows_read' => 4, 'rows_new' => 4,
            'gaps' => ['lines_read' => 6, 'other_countries' => 1, 'no_ingredients' => ['SYN-DEMO-4'], 'no_brand' => 0],
            'quality' => [
                'generated_on' => '2026-12-06',
                'counts' => ['read' => 4, 'new' => 4, 'changed' => 0, 'removed' => 0, 'unchanged' => 0],
                'previous' => null,
                'current_rows' => 4,
                'nulls' => [['field' => 'ingredients', 'null' => 1, 'total' => 4]],
                'conflicts' => ['count' => 0, 'listed' => []],
                'needs_attention' => true,
            ],
        ]);

        $products = [
            ['SYN-DEMO-1', 'Synthetic demo shampoo', 'Synthetic Alpha', 'en:synthetic-shampoos', ['Aqua', 'Synthetic surfactant', 'Glycerin', 'Parfum', 'Citric acid']],
            ['SYN-DEMO-2', 'Synthetic demo body lotion', 'Synthetic Beta', 'en:synthetic-body-lotions', ['Aqua', 'Glycerin', 'Cetyl alcohol', 'Parfum']],
            ['SYN-DEMO-3', 'Synthetic demo hair oil', 'Synthetic Alpha', 'en:synthetic-hair-oils', ['Synthetic carrier oil', 'Parfum']],
            ['SYN-DEMO-4', 'Synthetic demo soap with no list', 'Synthetic Gamma', 'en:synthetic-soaps', []],
        ];

        foreach ($products as [$code, $name, $brand, $category, $ingredients]) {
            $product = ObfProduct::factory()->create([
                'code' => $code, 'name' => $name, 'brand' => $brand, 'brands_raw' => $brand, 'category' => $category, 'categories' => [$category],
                'ingredients_text' => $ingredients === [] ? null : implode(', ', $ingredients), 'ingredient_count' => count($ingredients),
                'source_url' => "https://example.test/synthetic-obf-demo/{$code}", 'source_modified_on' => '2026-11-01', 'retrieved_at' => '2026-12-06',
                'first_import_id' => $import->id, 'last_import_id' => $import->id,
            ]);

            foreach ($ingredients as $index => $ingredient) {
                ObfProductIngredient::factory()->create(['obf_product_id' => $product->id, 'position' => $index + 1, 'name' => $ingredient]);
            }
        }
    }
}
