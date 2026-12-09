<?php

namespace App\Actions\Backup;

use App\Exceptions\Domain\BackupException;
use App\Support\Backup\BackupStore;
use App\Support\Backup\OffsiteStore;

/**
 * Disaster recovery: brings one backup (the newest, or the one named) from the off-site disk into the local backup directory, file and manifest, so `backup:verify` and
 * `backup:restore` work on it as on any local backup. It never overwrites a local file and does not decrypt anything: the key stays on the operator's side.
 */
final class FetchOffsiteBackupAction
{
    public function __construct(private readonly BackupStore $store, private readonly OffsiteStore $offsite) {}

    /** @return string The local path of the fetched backup. @throws BackupException */
    public function __invoke(?string $name = null): string
    {
        $disk = $this->offsite->disk();
        $remote = $name === null || $name === '' ? ($this->offsite->files()[0] ?? null) : $this->offsite->path(basename($name));
        if ($remote === null) {
            throw BackupException::offsiteNoneFound();
        }
        $remoteManifest = $this->offsite->manifestPath($remote);
        if (! $disk->exists($remote) || ! $disk->exists($remoteManifest)) {
            throw BackupException::fileMissing(basename($remote));
        }

        $this->store->ensureDirectory();
        $local = $this->store->pathFor(basename($remote));
        if (file_exists($local)) {
            throw BackupException::localExists(basename($remote));
        }

        foreach ([[$remote, $local], [$remoteManifest, $this->store->manifestPath($local)]] as [$from, $to]) {
            $stream = $disk->readStream($from);
            $target = fopen($to, 'wb');
            if ($stream === null || $target === false) {
                throw BackupException::offsiteFailed($from);
            }
            stream_copy_to_stream($stream, $target);
            fclose($stream);
            fclose($target);
            chmod($to, 0600);
        }

        return $local;
    }
}
