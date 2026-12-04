<?php

namespace App\Support\Sync;

use App\Exceptions\Domain\DesktopExportException;
use App\Support\Desktop\MirrorRowReader;
use App\Support\Desktop\MirrorRowValidator;
use App\Support\Desktop\MirrorSchema;

/** What the server holds now for one mirrored record, seen as one tenant sees it: the row and its version token. Reads the mirror schema once. */
final class SyncStateReader
{
    private ?MirrorSchema $schema = null;

    private ?MirrorRowReader $reader = null;

    /** @throws DesktopExportException When the mirror schema file cannot be read. */
    public function schema(): MirrorSchema
    {
        return $this->schema ??= MirrorSchema::load();
    }

    public function validator(): MirrorRowValidator
    {
        return new MirrorRowValidator($this->schema());
    }

    /** @return array<string, string|int|bool|null>|null */
    public function row(string $table, string $recordId, string $tenantId): ?array
    {
        return $this->reader()->find($table, $recordId, $tenantId);
    }

    /**
     * @param  list<string>|null  $ids
     * @return list<array<string, string|int|bool|null>>
     */
    public function rows(string $table, string $tenantId, ?array $ids = null): array
    {
        return $this->reader()->rows($table, $tenantId, $ids);
    }

    /** @param  array<string, string|int|bool|null>|null  $row */
    public function version(?array $row): ?string
    {
        return $this->reader()->versionOf($row);
    }

    /** @return array{table: string, record_id: string, row: array<string, string|int|bool|null>|null, version: string|null} */
    public function state(string $table, string $recordId, string $tenantId): array
    {
        $row = $this->row($table, $recordId, $tenantId);

        return ['table' => $table, 'record_id' => $recordId, 'row' => $row, 'version' => $this->version($row)];
    }

    private function reader(): MirrorRowReader
    {
        return $this->reader ??= new MirrorRowReader($this->schema());
    }
}
