<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\IfraCategory;
use App\Models\IfraProductType;
use App\Models\ReferenceImport;
use App\Support\Clock\Clock;
use App\Support\DTOs\IfraGuidanceParse;
use App\Support\DTOs\StoredSourceFile;

/**
 * Writes the IFRA categories (with the guidance's wording) and the product types it places in them. A product type that moves category or
 * disappears from a later guidance shows in the report; nothing is deleted.
 */
final class ImportIfraCategoriesAction
{
    public function __construct(private Clock $clock) {}

    public function __invoke(IfraGuidanceParse $parse, StoredSourceFile $file, string $guidanceUrl, string $documentVersion): ReferenceImport
    {
        $now = $this->clock->now();
        $retrievedAt = $now->toDateString();
        $limit = (int) config('reference_data.report_list_limit', 200);
        $confidence = config('reference_data.confidence');

        $import = ReferenceImport::query()->create([
            'dataset' => ReferenceDataset::IfraCategories,
            'source_url' => $guidanceUrl,
            'retrieved_at' => $retrievedAt,
            'document_version' => $documentVersion,
            'file_name' => $file->fileName,
            'file_sha256' => $file->sha256,
            'file_bytes' => $file->bytes,
            'stored_path' => $file->storedPath,
            'rows_read' => count($parse->categories) + count($parse->productTypes),
            'gaps' => $parse->gaps,
            'report' => [],
            'licence_note' => config('reference_data.licences.ifra.attribution'),
        ]);

        $meta = ['source_url' => $guidanceUrl, 'retrieved_at' => $retrievedAt, 'document_version' => $documentVersion, 'confidence' => $confidence, 'last_import_id' => $import->getKey()];
        $new = [];
        $changed = [];
        $unchanged = 0;

        $storedCategories = IfraCategory::query()->get()->keyBy('code');

        foreach ($parse->categories as $category) {
            $existing = $storedCategories->get($category['code']);
            $attributes = ['group_code' => $category['group_code'], 'position' => $category['position'], 'description' => $category['description'], 'removed_at' => null];

            if ($existing === null) {
                IfraCategory::query()->create(['code' => $category['code']] + $attributes + $meta);
                $new[] = 'category '.$category['code'];

                continue;
            }

            $different = $existing->group_code !== $category['group_code'] || $existing->description !== $category['description'] || $existing->removed_at !== null;
            $existing->fill($attributes + $meta)->save();

            if ($different) {
                $changed[] = ['label' => 'category '.$category['code'], 'changes' => []];
            } else {
                $unchanged++;
            }
        }

        $removed = [];

        foreach ($storedCategories as $code => $existing) {
            if ($existing->removed_at === null && ! in_array((string) $code, array_column($parse->categories, 'code'), true)) {
                $existing->forceFill(['removed_at' => $now])->save();
                $removed[] = 'category '.$code;
            }
        }

        $storedTypes = IfraProductType::query()->get()->keyBy('product_type_hash');
        $seen = [];

        foreach ($parse->productTypes as $type) {
            $seen[$type['hash']] = true;
            $existing = $storedTypes->get($type['hash']);

            if ($existing === null) {
                IfraProductType::query()->create([
                    'category_code' => $type['category_code'],
                    'product_type' => $type['product_type'],
                    'product_type_hash' => $type['hash'],
                    'first_import_id' => $import->getKey(),
                ] + $meta);
                $new[] = 'product type '.mb_substr($type['product_type'], 0, 80);

                continue;
            }

            $different = $existing->category_code !== $type['category_code'] || $existing->removed_at !== null;
            $before = $existing->category_code;
            $existing->fill(['category_code' => $type['category_code'], 'removed_at' => null] + $meta)->save();

            if ($different) {
                $changed[] = ['label' => 'product type '.mb_substr($type['product_type'], 0, 80), 'changes' => ['category_code' => ['old' => $before, 'new' => $type['category_code']]]];
            } else {
                $unchanged++;
            }
        }

        foreach ($storedTypes as $hash => $existing) {
            if (! isset($seen[$hash]) && $existing->removed_at === null) {
                $existing->forceFill(['removed_at' => $now])->save();
                $removed[] = 'product type '.mb_substr($existing->product_type, 0, 80);
            }
        }

        $import->forceFill([
            'rows_new' => count($new),
            'rows_changed' => count($changed),
            'rows_removed' => count($removed),
            'rows_unchanged' => $unchanged,
            'report' => [
                'new' => ['count' => count($new), 'listed' => array_slice($new, 0, $limit)],
                'changed' => ['count' => count($changed), 'listed' => array_slice($changed, 0, $limit)],
                'removed' => ['count' => count($removed), 'listed' => array_slice($removed, 0, $limit)],
                'returned' => ['count' => 0, 'listed' => []],
            ],
        ])->save();

        return $import;
    }
}
