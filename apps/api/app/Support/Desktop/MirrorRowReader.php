<?php

namespace App\Support\Desktop;

use App\Models\FormulaLine;
use Illuminate\Support\Facades\DB;

/**
 * Reads rows of the mirrored tables exactly as the desktop sees them: only the mirrored columns, wire-typed, restricted to what one tenant may
 * receive (its own rows and the shared ones). The ONE reader behind the snapshot (`desktop:export`), the incremental pull and the conflict check
 * of a push, so a version token computed anywhere is computed from the same row. Formula lines are opened with the tenant key (U-02).
 */
final class MirrorRowReader
{
    public function __construct(private readonly MirrorSchema $schema) {}

    /**
     * @param  list<string>|null  $ids  only these records (null = all of the tenant's)
     * @return list<array<string, string|int|bool|null>>
     */
    public function rows(string $table, string $tenantId, ?array $ids = null): array
    {
        if ($table === 'formula_lines') {
            return $this->lineRows($tenantId, $ids);
        }

        $query = DB::table($table)->select($this->schema->columnNames($table))->orderBy('id');
        match ($table) {
            'tenants' => $query->where('id', $tenantId),
            'formulas' => $query->where('tenant_id', $tenantId),
            'formula_versions' => $query->whereIn('formula_id', DB::table('formulas')->where('tenant_id', $tenantId)->select('id')),
            default => $query->where(fn ($scope) => $scope->whereNull('tenant_id')->orWhere('tenant_id', $tenantId)),
        };
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query->get()->map(fn (object $row): array => $this->typed($table, (array) $row))->all();
    }

    /** @return array<string, string|int|bool|null>|null The row, or null when it does not exist or is not this tenant's to see. */
    public function find(string $table, string $id, string $tenantId): ?array
    {
        return $this->rows($table, $tenantId, [$id])[0] ?? null;
    }

    /** The version token of a row (the same one the snapshot carries), or null for a missing row. */
    public function versionOf(?array $row): ?string
    {
        return $row === null ? null : RecordVersion::of($row);
    }

    /**
     * @param  list<string>|null  $ids
     * @return list<array<string, string|int|bool|null>>
     */
    private function lineRows(string $tenantId, ?array $ids): array
    {
        $versionIds = DB::table('formula_versions')
            ->whereIn('formula_id', DB::table('formulas')->where('tenant_id', $tenantId)->select('id'))
            ->select('id');

        $query = FormulaLine::query()->whereIn('formula_version_id', $versionIds)->orderBy('id');
        if ($ids !== null) {
            $query->whereKey($ids);
        }

        return $query->get()
            ->map(fn (FormulaLine $line): array => $this->typed('formula_lines', collect($this->schema->columnNames('formula_lines'))->mapWithKeys(fn (string $column): array => [$column => $line->{$column}])->all()))
            ->all();
    }

    /**
     * Wire types: booleans as booleans, integers as ints, everything else a string (decimals exactly as the database prints them).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, string|int|bool|null>
     */
    private function typed(string $table, array $row): array
    {
        $out = [];
        foreach ($this->schema->tables[$table]['columns'] as $column) {
            $value = $row[$column['name']] ?? null;
            $out[$column['name']] = match (true) {
                $value === null => null,
                $column['type'] === 'boolean' => (bool) $value,
                $column['type'] === 'integer' => (int) $value,
                default => (string) $value,
            };
        }

        return $out;
    }
}
