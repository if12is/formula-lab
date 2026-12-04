<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Models\ReferenceImport;
use App\Support\Clock\Clock;
use App\Support\DTOs\ReferenceFileParse;
use App\Support\DTOs\StoredSourceFile;
use App\Support\ReferenceData\ReferenceDiff;

/**
 * Writes the parsed IFRA overview: each standard with its limit per product category. A changed standard is updated in place (the report
 * names the fields and the categories whose limit moved), one missing from the file is marked removed, and a returning one is cleared.
 */
final class ImportIfraStandardsAction
{
    private const FIELDS = [
        'name', 'cas_comment', 'synonyms', 'type_raw', 'amendment', 'previous_publication_years', 'last_publication_year', 'implementation_existing',
        'implementation_new', 'intrinsic_property', 'flavour_note', 'prohibition_notes', 'phototoxicity_note', 'restriction_notes',
        'specification_notes', 'contributions_other_sources', 'contributions_notes', 'cas_numbers', 'types',
    ];

    public function __construct(private Clock $clock) {}

    public function __invoke(ReferenceFileParse $parse, StoredSourceFile $file, string $overviewUrl): ReferenceImport
    {
        $now = $this->clock->now();
        $retrievedAt = $now->toDateString();
        $limit = (int) config('reference_data.report_list_limit', 200);
        $pdfTemplate = (string) config('reference_data.ifra.standard_pdf_url');

        $import = ReferenceImport::query()->create([
            'dataset' => ReferenceDataset::IfraStandards,
            'source_url' => $overviewUrl,
            'retrieved_at' => $retrievedAt,
            'document_version' => $parse->documentVersion,
            'file_name' => $file->fileName,
            'file_sha256' => $file->sha256,
            'file_bytes' => $file->bytes,
            'stored_path' => $file->storedPath,
            'rows_read' => count($parse->rows),
            'gaps' => $parse->gaps,
            'report' => [],
            'licence_note' => config('reference_data.licences.ifra.attribution'),
        ]);

        $stored = IfraStandard::query()->with('limits')->get()->keyBy('standard_key');
        $new = [];
        $changed = [];
        $returned = [];
        $unchanged = 0;
        $seen = [];

        foreach ($parse->rows as $row) {
            $seen[$row['key']] = true;
            $fields = $row['fields'];
            $limits = $fields['limits'];
            $attributes = [];

            foreach (self::FIELDS as $field) {
                $attributes[$field] = $fields[$field] ?? null;
            }

            $attributes += [
                'cas_text' => implode(' ', $fields['cas_numbers']),
                'standard_key' => $row['key'],
                'standard_url' => str_replace('{key}', $row['key'], $pdfTemplate),
                'overview_url' => $overviewUrl,
                'document_version' => $parse->documentVersion,
                'retrieved_at' => $retrievedAt,
                'confidence' => config('reference_data.confidence'),
                'row_hash' => $row['hash'],
                'last_import_id' => $import->getKey(),
                'removed_at' => null,
            ];
            $existing = $stored->get($row['key']);

            if ($existing === null) {
                $standard = IfraStandard::query()->create($attributes + ['first_import_id' => $import->getKey()]);
                $this->writeLimits($standard, $limits);
                $new[] = $row['label'];

                continue;
            }

            if ($existing->removed_at !== null) {
                $returned[] = $row['label'];
            }

            if ($existing->row_hash === $row['hash'] && $existing->removed_at === null) {
                $unchanged++;
                $existing->forceFill(['last_import_id' => $import->getKey(), 'document_version' => $parse->documentVersion, 'overview_url' => $overviewUrl, 'retrieved_at' => $retrievedAt])->save();

                continue;
            }

            $differences = ReferenceDiff::changes(array_merge($existing->getAttributes(), ['cas_numbers' => $existing->cas_numbers, 'types' => $existing->types]), $attributes, self::FIELDS);
            $limitChanges = $this->limitChanges($existing, $limits);
            $existing->fill($attributes)->save();
            $this->writeLimits($existing, $limits);

            if ($differences !== [] || $limitChanges !== []) {
                $changed[] = ['label' => $row['label'], 'changes' => $differences, 'limits' => $limitChanges];
            }
        }

        $removed = [];

        foreach ($stored as $key => $existing) {
            if (! isset($seen[$key]) && $existing->removed_at === null) {
                $existing->forceFill(['removed_at' => $now])->save();
                $removed[] = $existing->standard_key.' '.mb_substr($existing->name, 0, 80);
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

    /** @param  array<string, array{kind: string, limit_percent: string|null, raw_text: string|null}>  $limits */
    private function writeLimits(IfraStandard $standard, array $limits): void
    {
        $standard->limits()->delete();

        foreach ($limits as $code => $limit) {
            IfraStandardLimit::query()->create([
                'ifra_standard_id' => $standard->getKey(),
                'category_code' => (string) $code,
                'kind' => $limit['kind'],
                'limit_percent' => $limit['limit_percent'],
                'raw_text' => $limit['raw_text'],
            ]);
        }
    }

    /**
     * @param  array<string, array{kind: string, limit_percent: string|null, raw_text: string|null}>  $limits
     * @return array<string, array{old: string|null, new: string|null}>
     */
    private function limitChanges(IfraStandard $standard, array $limits): array
    {
        $old = [];

        foreach ($standard->limits as $limit) {
            $old[$limit->category_code] = $limit->kind->value.'|'.($limit->limit_percent ?? '').'|'.($limit->raw_text ?? '');
        }

        $changes = [];

        foreach ($limits as $code => $limit) {
            $new = $limit['kind'].'|'.($limit['limit_percent'] ?? '').'|'.($limit['raw_text'] ?? '');

            if (($old[(string) $code] ?? null) !== $new) {
                $changes[(string) $code] = ['old' => $old[(string) $code] ?? null, 'new' => $new];
            }
        }

        return $changes;
    }
}
