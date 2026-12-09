<?php

namespace App\Actions\Backup;

use App\Exceptions\Domain\BackupException;
use App\Support\Backup\BackupStore;
use App\Support\Backup\OffsiteStore;

/**
 * Copies one local backup (the encrypted file, then its manifest) to the off-site disk and checks what arrived: the same size, and the same SHA-256 when the disk can be read
 * back. The manifest goes last, so a manifest off-site means the file beside it is complete. A failed copy removes what it wrote and raises.
 */
final class CopyBackupOffsiteAction
{
    public function __construct(private readonly BackupStore $store, private readonly OffsiteStore $offsite) {}

    /** @throws BackupException */
    public function __invoke(string $localPath): string
    {
        $remote = $this->offsite->path(basename($localPath));
        $remoteManifest = $this->offsite->manifestPath($remote);
        $disk = $this->offsite->disk();

        try {
            $this->put($remote, $localPath);
            $this->put($remoteManifest, $this->store->manifestPath($localPath));

            $this->assertSame($remote, filesize($localPath), hash_file('sha256', $localPath));
            $this->assertSame($remoteManifest, filesize($this->store->manifestPath($localPath)), hash_file('sha256', $this->store->manifestPath($localPath)));
        } catch (\Throwable $exception) {
            foreach ([$remote, $remoteManifest] as $path) {
                try {
                    $disk->delete($path);
                } catch (\Throwable) {
                    // The disk being unreachable is the reason the copy failed; the original error is the one to report.
                }
            }

            throw $exception instanceof BackupException ? $exception : BackupException::offsiteFailed($exception->getMessage());
        }

        return $remote;
    }

    private function put(string $remotePath, string $localPath): void
    {
        $handle = fopen($localPath, 'rb');
        try {
            if ($this->offsite->disk()->writeStream($remotePath, $handle) === false) {
                throw BackupException::offsiteFailed($remotePath);
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /** @throws BackupException */
    private function assertSame(string $remotePath, int|false $size, string|false $sha256): void
    {
        $disk = $this->offsite->disk();
        if ($disk->size($remotePath) !== $size) {
            throw BackupException::offsiteMismatch($remotePath);
        }

        $stream = $disk->readStream($remotePath);
        if ($stream === null) {
            throw BackupException::offsiteMismatch($remotePath);
        }
        $context = hash_init('sha256');
        hash_update_stream($context, $stream);
        fclose($stream);
        if (! hash_equals((string) $sha256, hash_final($context))) {
            throw BackupException::offsiteMismatch($remotePath);
        }
    }
}
