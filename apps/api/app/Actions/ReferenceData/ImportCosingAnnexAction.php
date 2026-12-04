<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\CosingEntry;
use App\Models\ReferenceImport;
use App\Support\Clock\Clock;
use App\Support\DTOs\ReferenceFileParse;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\ReferenceDiff;

/**
 * Writes one parsed CosIng annex: a new entry is added, a changed one is updated (the report says which fields), one that is no longer in the
 * file is marked removed (never deleted) and one that comes back is cleared. The import record keeps the counts and the report.
 */
final class ImportCosingAnnexAction
{
    /** Fields compared for the report; the row hash decides whether anything changed at all. */
    private const FIELDS = [
        'chemical_name', 'inci_name', 'cas_raw', 'ec_raw', 'colour', 'product_type', 'max_concentration_raw', 'other', 'conditions', 'regulation',
        'other_regulations', 'sccs_opinions', 'iupac_name', 'identified_ingredients', 'cmr', 'updated_on',
    ];

    public function __construct(private Clock $clock) {}

    public function __invoke(CosingAnnex $annex, ReferenceFileParse $parse, StoredSourceFile $file, string $sourceUrl): ReferenceImport
    {
        $now = $this->clock->now();
        $retrievedAt = $now->toDateString();
        $limit = (int) config('reference_data.report_list_limit', 200);

        $import = ReferenceImport::query()->create([
            'dataset' => ReferenceDataset::forAnnex($annex),
            'source_url' => $sourceUrl,
            'retrieved_at' => $retrievedAt,
            'document_version' => $parse->documentVersion,
            'file_name' => $file->fileName,
            'file_sha256' => $file->sha256,
            'file_bytes' => $file->bytes,
            'stored_path' => $file->storedPath,
            'rows_read' => count($parse->rows),
            'gaps' => $parse->gaps,
            'report' => [],
            'licence_note' => config('reference_data.licences.cosing.attribution'),
        ]);

        $stored = CosingEntry::query()->where('annex', $annex)->get()->keyBy('entry_key');
        $new = [];
        $changed = [];
        $returned = [];
        $unchanged = 0;
        $seen = [];

        foreach ($parse->rows as $row) {
            $seen[$row['key']] = true;
            $fields = $row['fields'];
            $attributes = [
                'annex' => $annex,
                'ref_number' => $fields['ref_number'],
                'entry_key' => $row['key'],
                'chemical_name' => $fields['chemical_name'],
                'inci_name' => $fields['inci_name'],
                'cas_raw' => $fields['cas_raw'],
                'cas_numbers' => $fields['cas_numbers'],
                'ec_raw' => $fields['ec_raw'],
                'colour' => $fields['colour'],
                'product_type' => $fields['product_type'],
                'max_concentration_raw' => $fields['max_concentration_raw'],
                'max_percent' => $fields['max_percent'],
                'other' => $fields['other'],
                'conditions' => $fields['conditions'],
                'regulation' => $fields['regulation'],
                'other_regulations' => $fields['other_regulations'],
                'sccs_opinions' => $fields['sccs_opinions'],
                'iupac_name' => $fields['iupac_name'],
                'identified_ingredients' => $fields['identified_ingredients'],
                'cmr' => $fields['cmr'],
                'updated_on' => $fields['updated_on'],
                'row_hash' => $row['hash'],
            ];
            $meta = [
                'document_version' => $parse->documentVersion,
                'source_url' => $sourceUrl,
                'retrieved_at' => $retrievedAt,
                'confidence' => config('reference_data.confidence'),
                'last_import_id' => $import->getKey(),
            ];
            $existing = $stored->get($row['key']);

            if ($existing === null) {
                CosingEntry::query()->create($attributes + $meta + ['first_import_id' => $import->getKey()]);
                $new[] = $row['label'];

                continue;
            }

            if ($existing->removed_at !== null) {
                $returned[] = $row['label'];
            }

            if ($existing->row_hash !== $row['hash'] || $existing->removed_at !== null) {
                $differences = ReferenceDiff::changes($existing->getAttributes(), $attributes, self::FIELDS);
                $existing->fill($attributes + $meta + ['removed_at' => null])->save();

                if ($existing->wasChanged('row_hash') || $differences !== []) {
                    $changed[] = ['label' => $row['label'], 'changes' => $differences];
                }

                continue;
            }

            $unchanged++;
        }

        $removed = [];

        foreach ($stored as $key => $existing) {
            if (! isset($seen[$key]) && $existing->removed_at === null) {
                $existing->forceFill(['removed_at' => $now])->save();
                $removed[] = "{$annex->value} {$existing->ref_number} ".mb_substr($existing->chemical_name, 0, 80);
            }
        }

        // Every entry the file still lists was seen by this import.
        CosingEntry::query()->where('annex', $annex)->whereNull('removed_at')->update([
            'last_import_id' => $import->getKey(),
            'document_version' => $parse->documentVersion,
            'source_url' => $sourceUrl,
            'retrieved_at' => $retrievedAt,
        ]);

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
