<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\IfraCategory;
use App\Models\IfraProductType;
use App\Models\ReferenceImport;

/**
 * Writes the imported IFRA categories as the versioned data file the engine side reads (packages/engine/data/ifra-categories.json): each
 * category with the guidance's wording and the product types placed in it, plus where and when it was read. Deterministic: the same
 * tables give the same bytes (no export timestamp; the retrieval date is the import's).
 */
final class ExportIfraCategoriesAction
{
    /** @return int The number of categories written. */
    public function __invoke(string $path): int
    {
        $import = ReferenceImport::query()->where('dataset', ReferenceDataset::IfraCategories)->latest('created_at')->first();
        $categories = IfraCategory::query()->whereNull('removed_at')->orderBy('position')->get();
        $types = IfraProductType::query()->whereNull('removed_at')->get()->sortBy('product_type', SORT_STRING)->groupBy('category_code');

        $document = [
            'id' => 'ifra-categories',
            'source' => [
                'publisher' => config('reference_data.ifra.publisher'),
                'document' => 'IFRA '.config('reference_data.ifra.amendment_label').': Guidance for the use of IFRA Standards (Table 11 and Table 12)',
                'url' => $import?->source_url,
                'retrievedAt' => $import?->retrieved_at->toDateString(),
                'documentVersion' => $import?->document_version,
                'fileSha256' => $import?->file_sha256,
                'confidence' => config('reference_data.confidence'),
                'attribution' => config('reference_data.licences.ifra.attribution'),
                'licenceVerified' => config('reference_data.licences.ifra.verified'),
            ],
            'categories' => $categories->map(fn (IfraCategory $category): array => [
                'code' => $category->code,
                'group' => $category->group_code,
                'description' => $category->description,
                'productTypes' => ($types->get($category->code) ?? collect())->map(fn (IfraProductType $type): string => $type->product_type)->values()->all(),
            ])->values()->all(),
        ];

        file_put_contents($path, json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

        return $categories->count();
    }
}
