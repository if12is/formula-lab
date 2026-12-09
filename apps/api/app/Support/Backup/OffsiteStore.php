<?php

namespace App\Support\Backup;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * The off-site copy of the backups (OWNER-DECISIONS item 10): an S3-compatible disk (config filesystems.disks.backup_offsite) reached only through Laravel's filesystem
 * contract, so a test fakes it with a local disk and production points it at AWS S3, Backblaze B2, Cloudflare R2 or MinIO. Files are the same encrypted `.flbak` and
 * manifest pair as on the local disk: the bucket never sees plaintext and never holds the key.
 */
final class OffsiteStore
{
    public function enabled(): bool
    {
        return (bool) config('backup.offsite.enabled');
    }

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('backup.offsite.disk'));
    }

    public function path(string $fileName): string
    {
        $prefix = trim((string) config('backup.offsite.prefix'), '/');

        return ($prefix === '' ? '' : $prefix.'/').$fileName;
    }

    public function manifestPath(string $backupPath): string
    {
        return $backupPath.BackupStore::MANIFEST_SUFFIX;
    }

    /** @return list<string> Remote paths of the backup files, newest first (the name carries the UTC time). */
    public function files(): array
    {
        $prefix = trim((string) config('backup.offsite.prefix'), '/');
        $files = array_values(array_filter(
            $this->disk()->files($prefix),
            fn (string $path): bool => str_ends_with($path, BackupStore::EXTENSION),
        ));
        rsort($files);

        return $files;
    }
}
