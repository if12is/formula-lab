<?php

namespace App\Support\Desktop;

use App\Support\CanonicalJson;

/**
 * The per-record version token of the desktop sync: SHA-256 of the canonical JSON of the record's mirrored columns (the twin of
 * apps/desktop/src/sync/version.ts). Integers are written as strings (canonical JSON forbids numbers), booleans stay booleans.
 * A shared golden vector (apps/desktop/tests/fixtures/record-version.json) is asserted on both sides.
 */
final class RecordVersion
{
    /** @param  array<string, string|int|bool|null>  $row */
    public static function of(array $row): string
    {
        return CanonicalJson::hash(array_map(fn (string|int|bool|null $value): string|bool|null => is_int($value) ? (string) $value : $value, $row));
    }

    /**
     * SHA-256 over the sorted "table:id:version" lines of every row (the twin of apps/desktop/src/sync/snapshot-id.ts).
     *
     * @param  array<string, list<array{row: array<string, mixed>, version: string}>>  $tables
     */
    public static function snapshotId(array $tables): string
    {
        $lines = [];
        foreach ($tables as $table => $rows) {
            foreach ($rows as $entry) {
                $lines[] = $table.':'.$entry['row']['id'].':'.$entry['version'];
            }
        }
        sort($lines, SORT_STRING);

        return hash('sha256', implode("\n", $lines));
    }
}
