<?php

namespace App\Actions\Desktop;

use App\Exceptions\Domain\DesktopExportException;
use App\Models\DatasetVersion;
use App\Support\Currencies;
use App\Support\Desktop\MirrorRowReader;
use App\Support\Desktop\MirrorSchema;
use App\Support\Desktop\RecordVersion;
use Illuminate\Support\Facades\DB;

/**
 * Builds the full offline snapshot of one tenant: the rows of every mirrored table (only the mirrored columns), each with its
 * version token, plus the facts the desktop needs to cost offline (dataset version, base currency, supported currencies).
 * Read-only. Formula lines are opened with the tenant key (U-02) so the desktop gets plaintext values: see the spec for why
 * and what that means for the file. The rows are read by MirrorRowReader, shared with the incremental pull.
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

        $reader = new MirrorRowReader($schema);
        $tables = [];
        foreach ($schema->tableNames() as $table) {
            $tables[$table] = array_map(
                fn (array $row): array => ['row' => $row, 'version' => RecordVersion::of($row)],
                $reader->rows($table, $tenantId),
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
}
