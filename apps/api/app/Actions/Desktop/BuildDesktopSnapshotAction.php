<?php

namespace App\Actions\Desktop;

use App\Exceptions\Domain\DesktopExportException;
use App\Models\DatasetVersion;
use App\Models\FormulaLine;
use App\Support\Currencies;
use App\Support\Desktop\MirrorSchema;
use App\Support\Desktop\RecordVersion;
use Illuminate\Support\Facades\DB;

/**
 * Builds the full offline snapshot of one tenant: the rows of every mirrored table (only the mirrored columns), each with its
 * version token, plus the facts the desktop needs to cost offline (dataset version, base currency, supported currencies).
 * Read-only. Formula lines are opened with the tenant key (U-02) so the desktop gets plaintext values: see the spec for why
 * and what that means for the file.
 */
final class BuildDesktopSnapshotAction
{
    /**
     * @return array<string, mixed>
     *
     * @throws DesktopExportException
     */
    public function __invoke(string $tenantId, MirrorSchema $schema): array
    {
        if (! DB::table('tenants')->where('id', $tenantId)->exists()) {
            throw DesktopExportException::unknownTenant($tenantId);
        }

        $tables = [];
        foreach ($schema->tableNames() as $table) {
            $tables[$table] = array_map(
                fn (array $row): array => ['row' => $row, 'version' => RecordVersion::of($row)],
                $this->rows($table, $tenantId, $schema),
            );
        }

        return [
            'format' => 'fl-desktop-snapshot',
            'version' => (int) config('desktop.snapshot_version'),
            'schema_version' => $schema->schemaVersion,
            'tenant_id' => $tenantId,
            'snapshot_id' => RecordVersion::snapshotId($tables),
            'meta' => [
                'dataset_version' => DatasetVersion::query()->latest('created_at')->value('id') ?? config('formula.unpublished_dataset_version'),
                'base_currency' => Currencies::base(),
                'supported_currencies' => Currencies::codes(),
            ],
            'tables' => $tables,
        ];
    }

    /**
     * @return list<array<string, string|int|bool|null>>
     */
    private function rows(string $table, string $tenantId, MirrorSchema $schema): array
    {
        if ($table === 'formula_lines') {
            return $this->lineRows($tenantId, $schema);
        }

        $query = DB::table($table)->select($schema->columnNames($table))->orderBy('id');
        match ($table) {
            'tenants' => $query->where('id', $tenantId),
            'formulas' => $query->where('tenant_id', $tenantId),
            'formula_versions' => $query->whereIn('formula_id', DB::table('formulas')->where('tenant_id', $tenantId)->select('id')),
            default => $query->where(fn ($scope) => $scope->whereNull('tenant_id')->orWhere('tenant_id', $tenantId)),
        };

        return $query->get()->map(fn (object $row): array => $this->typed($table, (array) $row, $schema))->all();
    }

    /** @return list<array<string, string|int|bool|null>> */
    private function lineRows(string $tenantId, MirrorSchema $schema): array
    {
        $versionIds = DB::table('formula_versions')
            ->whereIn('formula_id', DB::table('formulas')->where('tenant_id', $tenantId)->select('id'))
            ->select('id');

        return FormulaLine::query()->whereIn('formula_version_id', $versionIds)->orderBy('id')->get()
            ->map(fn (FormulaLine $line): array => $this->typed('formula_lines', collect($schema->columnNames('formula_lines'))->mapWithKeys(fn (string $column): array => [$column => $line->{$column}])->all(), $schema))
            ->all();
    }

    /**
     * Wire types: booleans as booleans, integers as ints, everything else a string (decimals exactly as the database prints them).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, string|int|bool|null>
     */
    private function typed(string $table, array $row, MirrorSchema $schema): array
    {
        $out = [];
        foreach ($schema->tables[$table]['columns'] as $column) {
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
