<?php

namespace App\Actions\UsageRanges;

use App\Models\UsageRange;
use App\Models\UsageRangeImport;
use App\Support\Clock\Clock;
use App\Support\DTOs\StoredSourceFile;
use App\Support\UsageRanges\CpdatReadCounts;
use App\Support\UsageRanges\UsageRangeGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the usage ranges of one CPDat file: a group that is new is added, one whose statistics changed is updated, one that the file no longer
 * has is marked removed (never deleted), one that came back is current again. The import row says what the file held and what was left out.
 */
final class ImportUsageRangesAction
{
    private const CHUNK = 500;

    public function __construct(private Clock $clock) {}

    /** @param  list<UsageRangeGroup>  $groups */
    public function __invoke(array $groups, CpdatReadCounts $counts, StoredSourceFile $file, string $sourceUrl, ?string $documentVersion): UsageRangeImport
    {
        $now = $this->clock->now();
        $retrievedAt = $now->toDateString();
        $confidence = (string) config('usage_ranges.confidence');

        $import = UsageRangeImport::query()->create([
            'dataset' => config('usage_ranges.dataset'),
            'source_url' => $sourceUrl,
            'retrieved_at' => $retrievedAt,
            'document_version' => $documentVersion,
            'file_name' => $file->fileName,
            'file_sha256' => $file->sha256,
            'file_bytes' => $file->bytes,
            'stored_path' => $file->storedPath,
            'rows_read' => $counts->read,
            'rows_in_scope' => $counts->inScope,
            'rows_used' => $counts->used,
            'rows_excluded' => $counts->excluded,
            'filters' => ['scope' => config('usage_ranges.scope'), 'records' => config('usage_ranges.records')],
            'licence_note' => config('usage_ranges.licence.attribution'),
        ]);

        $stored = UsageRange::query()->get(['id', 'level', 'puc_general_category', 'puc_product_family', 'puc_product_type', 'substance_key', 'row_hash', 'removed_at'])
            ->keyBy(fn (UsageRange $row): string => implode("\x1f", [$row->level->value, $row->puc_general_category, $row->puc_product_family, $row->puc_product_type, $row->substance_key]));

        $new = [];
        $changedIds = [];
        $unchanged = 0;
        $seen = [];

        foreach ($groups as $group) {
            $key = $group->key();
            $seen[$key] = true;
            $existing = $stored->get($key);
            $attributes = $this->attributes($group, $sourceUrl, $retrievedAt, $confidence, $import->getKey());

            if ($existing === null) {
                $new[] = $attributes + ['id' => (string) Str::uuid(), 'first_import_id' => $import->getKey(), 'created_at' => $now, 'updated_at' => $now];

                continue;
            }

            if ($existing->row_hash === $group->hash() && $existing->removed_at === null) {
                $unchanged++;
                DB::table('usage_ranges')->where('id', $existing->getKey())->update(['last_import_id' => $import->getKey()]);

                continue;
            }

            $changedIds[] = $existing->getKey();
            DB::table('usage_ranges')->where('id', $existing->getKey())->update($attributes + ['removed_at' => null, 'updated_at' => $now]);
        }

        foreach (array_chunk($new, self::CHUNK) as $chunk) {
            DB::table('usage_ranges')->insert($chunk);
        }

        $removed = 0;

        foreach ($stored as $key => $existing) {
            if (! isset($seen[(string) $key]) && $existing->removed_at === null) {
                DB::table('usage_ranges')->where('id', $existing->getKey())->update(['removed_at' => $now, 'last_import_id' => $import->getKey(), 'updated_at' => $now]);
                $removed++;
            }
        }

        $import->forceFill([
            'groups_new' => count($new),
            'groups_changed' => count($changedIds),
            'groups_removed' => $removed,
            'groups_unchanged' => $unchanged,
        ])->save();

        return $import;
    }

    /** @return array<string, mixed> */
    private function attributes(UsageRangeGroup $group, string $sourceUrl, string $retrievedAt, string $confidence, string $importId): array
    {
        return [
            'level' => $group->level->value,
            'puc_general_category' => $group->generalCategory,
            'puc_product_family' => $group->family,
            'puc_product_type' => $group->type,
            'substance_key' => $group->substanceKey,
            'dtxsid' => $group->dtxsid,
            'cas' => $group->cas,
            'substance_name' => $group->substanceName,
            'n_records' => $group->records,
            'n_documents' => $group->documents,
            'n_sources' => $group->sources,
            'min_percent' => $group->minPercent,
            'median_percent' => $group->medianPercent,
            'max_percent' => $group->maxPercent,
            'basis' => 'w/w',
            'record_kind' => 'reported',
            'source_url' => $sourceUrl,
            'retrieved_at' => $retrievedAt,
            'confidence' => $confidence,
            'row_hash' => $group->hash(),
            'last_import_id' => $importId,
        ];
    }
}
