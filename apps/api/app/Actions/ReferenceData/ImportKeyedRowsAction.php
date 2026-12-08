<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\ReferenceImport;
use App\Support\Clock\Clock;
use App\Support\DTOs\ReferenceFileParse;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\ReferenceDiff;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the rows of a hand-extracted dataset (Codex, DID list): a new row is added, a changed one updated (the report says which fields), one that is
 * no longer in the file is marked removed (never deleted) and one that comes back is cleared. The rows carry their own source address, page and
 * reading date from the file; the import record keeps the counts, the report and the licence note. (The CosIng importer keeps its own writer: its
 * rows take the source from the download, not from each line.)
 */
final class ImportKeyedRowsAction
{
    public function __construct(private Clock $clock) {}

    /**
     * @param  class-string<Model>  $model
     * @param  callable(Model): string  $keyOf  The identity key of a stored row (the same text the parser put in `key`).
     * @param  list<string>  $compareFields  Fields named in the report when a row changed.
     */
    public function __invoke(ReferenceDataset $dataset, string $model, callable $keyOf, array $compareFields, ReferenceFileParse $parse, StoredSourceFile $file, string $sourceUrl): ReferenceImport
    {
        $now = $this->clock->now();
        $limit = (int) config('reference_data.report_list_limit', 200);
        $licence = config('reference_data.licences.'.$dataset->licenceKey());

        $import = ReferenceImport::query()->create([
            'dataset' => $dataset,
            'source_url' => $sourceUrl,
            'retrieved_at' => $now->toDateString(),
            'document_version' => $parse->documentVersion,
            'file_name' => $file->fileName,
            'file_sha256' => $file->sha256,
            'file_bytes' => $file->bytes,
            'stored_path' => $file->storedPath,
            'rows_read' => count($parse->rows),
            'gaps' => $parse->gaps,
            'report' => [],
            'licence_note' => $licence['attribution'] ?? null,
        ]);

        $stored = $model::query()->get()->keyBy($keyOf);
        $new = $changed = $returned = $removed = [];
        $unchanged = 0;
        $seen = [];

        foreach ($parse->rows as $row) {
            $seen[$row['key']] = true;
            $attributes = $row['fields'] + ['confidence' => $dataset->confidence(), 'row_hash' => $row['hash'], 'last_import_id' => $import->getKey()];
            $existing = $stored->get($row['key']);

            if ($existing === null) {
                $model::query()->create($attributes + ['first_import_id' => $import->getKey()]);
                $new[] = $row['label'];

                continue;
            }

            if ($existing->removed_at !== null) {
                $returned[] = $row['label'];
            }

            if ($existing->row_hash === $row['hash'] && $existing->removed_at === null) {
                $unchanged++;
                $existing->forceFill(['last_import_id' => $import->getKey()])->save();

                continue;
            }

            $differences = ReferenceDiff::changes($existing->attributesToArray(), $attributes, $compareFields);
            $existing->fill($attributes + ['removed_at' => null])->save();
            $changed[] = ['label' => $row['label'], 'changes' => $differences];
        }

        foreach ($stored as $key => $existing) {
            if (! isset($seen[$key]) && $existing->removed_at === null) {
                $existing->forceFill(['removed_at' => $now])->save();
                $removed[] = $keyOf($existing);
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
                'returned' => ['count' => count($returned), 'listed' => array_slice($returned, 0, $limit)],
            ],
        ])->save();

        return $import;
    }
}
