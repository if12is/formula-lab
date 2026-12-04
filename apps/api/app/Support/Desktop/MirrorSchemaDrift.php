<?php

namespace App\Support\Desktop;

use Illuminate\Support\Facades\DB;

/**
 * Compares the mirror schema definition with the live PostgreSQL schema and lists every difference (D-08). A mirrored column that no
 * longer exists, changed to an incompatible type, or changed nullability; a table that is gone; and every PostgreSQL column of a
 * mirrored table that is neither mirrored nor listed as excluded (with a reason) so a new column cannot be forgotten. An excluded
 * column must be nullable or have a default, otherwise a row made offline could never be applied on the server.
 */
final class MirrorSchemaDrift
{
    /** @var array<string, list<string>> mirror type => PostgreSQL information_schema data_type values */
    private const COMPATIBLE = [
        'uuid' => ['uuid'],
        'string' => ['character varying', 'character'],
        'text' => ['text'],
        'decimal' => ['numeric'],
        'integer' => ['integer', 'bigint', 'smallint'],
        'boolean' => ['boolean'],
        'date' => ['date'],
        'timestamp' => ['timestamp without time zone', 'timestamp with time zone'],
    ];

    /** @return list<string> Human-readable differences; empty when the mirror matches PostgreSQL. */
    public function differences(MirrorSchema $schema): array
    {
        $problems = [];

        foreach ($schema->tables as $table => $definition) {
            $actual = DB::table('information_schema.columns')
                ->where('table_schema', 'public')
                ->where('table_name', $table)
                ->get(['column_name', 'data_type', 'is_nullable', 'column_default'])
                ->keyBy('column_name');

            if ($actual->isEmpty()) {
                $problems[] = "{$table}: table does not exist in PostgreSQL";

                continue;
            }

            $mirrored = [];
            foreach ($definition['columns'] as $column) {
                $mirrored[$column['name']] = true;
                $pg = $actual->get($column['name']);
                if ($pg === null) {
                    $problems[] = "{$table}.{$column['name']}: mirrored but missing in PostgreSQL";

                    continue;
                }
                if (! in_array($pg->data_type, self::COMPATIBLE[$column['type']] ?? [], true)) {
                    $problems[] = "{$table}.{$column['name']}: mirror type {$column['type']} is not compatible with PostgreSQL {$pg->data_type}";
                }
                if (($pg->is_nullable === 'YES') !== $column['nullable']) {
                    $problems[] = "{$table}.{$column['name']}: nullable differs (mirror ".($column['nullable'] ? 'yes' : 'no').', PostgreSQL '.strtolower($pg->is_nullable).')';
                }
            }

            foreach ($definition['excluded'] as $name => $reason) {
                if (isset($mirrored[$name])) {
                    $problems[] = "{$table}.{$name}: both mirrored and excluded";
                }
                if (trim((string) $reason) === '') {
                    $problems[] = "{$table}.{$name}: excluded without a reason";
                }
            }

            foreach ($actual as $name => $pg) {
                if (isset($mirrored[$name])) {
                    continue;
                }
                if (! array_key_exists($name, $definition['excluded'])) {
                    $problems[] = "{$table}.{$name}: exists in PostgreSQL but is neither mirrored nor excluded";
                } elseif ($pg->is_nullable === 'NO' && $pg->column_default === null) {
                    $problems[] = "{$table}.{$name}: excluded but NOT NULL without a default (an offline row could not be applied)";
                }
            }

            foreach (array_keys($definition['excluded']) as $name) {
                if (! $actual->has($name)) {
                    $problems[] = "{$table}.{$name}: listed as excluded but missing in PostgreSQL";
                }
            }
        }

        return $problems;
    }
}
