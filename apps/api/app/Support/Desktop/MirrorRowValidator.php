<?php

namespace App\Support\Desktop;

/**
 * Checks a row a device sent against the mirror schema: exactly the mirrored columns, each of the declared type, null only where the column
 * is nullable. Decimals must be plain decimal strings (a JSON number would already have lost precision). It validates SHAPE only: whether the
 * record may exist (foreign keys, tenant, uniqueness, business rules) is decided by the services that apply it.
 */
final class MirrorRowValidator
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(private readonly MirrorSchema $schema) {}

    /**
     * @param  array<string, mixed>  $row
     * @return list<string> What is wrong, one entry per column ("table.column: why"); empty when the row is well formed.
     */
    public function problems(string $table, array $row): array
    {
        if (! isset($this->schema->tables[$table])) {
            return ["{$table}: not a mirrored table"];
        }

        $problems = [];
        $known = [];
        foreach ($this->schema->tables[$table]['columns'] as $column) {
            $known[$column['name']] = true;
            if (! array_key_exists($column['name'], $row)) {
                $problems[] = "{$table}.{$column['name']}: missing";

                continue;
            }
            $value = $row[$column['name']];
            if ($value === null) {
                if (! $column['nullable']) {
                    $problems[] = "{$table}.{$column['name']}: required";
                }

                continue;
            }
            $problem = $this->typeProblem($column['type'], $value);
            if ($problem !== null) {
                $problems[] = "{$table}.{$column['name']}: {$problem}";
            }
        }
        foreach (array_keys($row) as $name) {
            if (! isset($known[$name])) {
                $problems[] = "{$table}.{$name}: not a mirrored column";
            }
        }

        return $problems;
    }

    private function typeProblem(string $type, mixed $value): ?string
    {
        return match ($type) {
            'boolean' => is_bool($value) ? null : 'must be a boolean',
            'integer' => is_int($value) ? null : 'must be an integer',
            'uuid' => is_string($value) && preg_match(self::UUID, $value) === 1 ? null : 'must be a uuid',
            'decimal' => is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value) === 1 ? null : 'must be a decimal string',
            'date' => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? null : 'must be a date (YYYY-MM-DD)',
            'timestamp' => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', $value) === 1 ? null : 'must be a timestamp',
            default => is_string($value) ? null : 'must be a string',
        };
    }
}
