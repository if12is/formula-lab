<?php

namespace App\Services\Desktop;

use App\Actions\Desktop\BuildDesktopSnapshotAction;
use App\Exceptions\Domain\DesktopExportException;
use App\Support\Desktop\MirrorSchema;
use Illuminate\Support\Facades\Log;

/** Owner/admin side of the offline pull: writes a tenant's snapshot file for the desktop app. */
final class DesktopSnapshotService
{
    public function __construct(private readonly BuildDesktopSnapshotAction $build) {}

    /**
     * Writes the snapshot to `$out` (never overwritten) and records that it was made.
     *
     * @return array{snapshot_id: string, rows: int}
     *
     * @throws DesktopExportException
     */
    public function export(string $tenantId, string $out): array
    {
        if ($tenantId === '') {
            throw DesktopExportException::tenantMissing();
        }
        if (file_exists($out)) {
            throw DesktopExportException::outExists($out);
        }

        $snapshot = ($this->build)($tenantId, MirrorSchema::load());
        file_put_contents($out, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
        chmod($out, 0600);

        $rows = array_sum(array_map('count', $snapshot['tables']));
        // The file holds the tenant's formulas in plaintext (U-02 encrypts them only at rest on the server): leave a trace of who made one.
        Log::notice('desktop.snapshot_exported', ['tenant_id' => $tenantId, 'snapshot_id' => $snapshot['snapshot_id'], 'rows' => $rows]);

        return ['snapshot_id' => $snapshot['snapshot_id'], 'rows' => $rows];
    }
}
