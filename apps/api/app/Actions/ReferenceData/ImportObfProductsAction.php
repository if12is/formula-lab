<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\ObfProduct;
use App\Models\ObfProductIngredient;
use App\Models\ReferenceImport;
use App\Support\DTOs\ReferenceFileParse;
use App\Support\DTOs\StoredSourceFile;

/**
 * E-09: writes the products of the Open Beauty Facts dump the same way every keyed import is written (new, changed, removed-but-never-deleted, returned;
 * ImportKeyedRowsAction), then rewrites the ingredient list of every product whose order or names differ from what is stored.
 */
final class ImportObfProductsAction
{
    public function __construct(private ImportKeyedRowsAction $products) {}

    public function __invoke(ReferenceFileParse $parse, StoredSourceFile $file, string $sourceUrl): ReferenceImport
    {
        $import = $this->products->__invoke(
            ReferenceDataset::ObfProducts,
            ObfProduct::class,
            fn (ObfProduct $row): string => $row->code,
            ['name', 'brands_raw', 'category', 'ingredients_text', 'ingredient_count', 'source_modified_on'],
            $parse,
            $file,
            $sourceUrl,
        );

        $ids = ObfProduct::query()->whereIn('code', array_column($parse->rows, 'key'))->pluck('id', 'code');
        $stored = ObfProductIngredient::query()->whereIn('obf_product_id', $ids->values())->orderBy('position')->get()->groupBy('obf_product_id');

        foreach ($parse->rows as $row) {
            $productId = $ids[$row['key']];
            $current = ($stored->get($productId) ?? collect())->map(fn (ObfProductIngredient $item): array => ['position' => $item->position, 'name' => $item->name, 'tag' => $item->tag])->values()->all();

            if ($current === $row['ingredients']) {
                continue;
            }

            ObfProductIngredient::query()->where('obf_product_id', $productId)->delete();

            foreach ($row['ingredients'] as $ingredient) {
                ObfProductIngredient::query()->create(['obf_product_id' => $productId] + $ingredient);
            }
        }

        return $import;
    }
}
