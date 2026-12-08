<?php

namespace App\Actions\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\DTOs\StoredSourceFile;
use Illuminate\Support\Facades\Storage;

/** Keeps a copy of a source file named by its SHA-256, so the import can be audited and repeated from exactly what was read. */
final class StoreSourceFileAction
{
    /**
     * @param  string  $bucket  The dataset folder the copy goes under.
     * @param  string  $localPath  A file on disk (a download already saved, or one the operator supplied).
     * @param  bool  $store  False for a dry run: the file is hashed but no copy is kept.
     *
     * @throws ReferenceDataFormatException
     */
    public function __invoke(string $bucket, string $localPath, string $fileName, bool $store = true): StoredSourceFile
    {
        if (! is_file($localPath) || ! is_readable($localPath)) {
            throw ReferenceDataFormatException::notAFile($localPath);
        }

        $sha256 = (string) hash_file('sha256', $localPath);
        $bytes = (int) filesize($localPath);
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $path = null;

        if ($store) {
            $disk = Storage::disk(config('reference_data.storage_disk'));
            $path = config('reference_data.storage_dir')."/raw/{$bucket}/{$sha256}".($extension === '' ? '' : ".{$extension}");

            if (! $disk->exists($path)) {
                // Streamed: a bulk dump (E-09, about 100 MB) is never read into memory whole.
                $source = fopen($localPath, 'rb');

                if ($source === false) {
                    throw ReferenceDataFormatException::notAFile($localPath);
                }

                try {
                    $disk->writeStream($path, $source);
                } finally {
                    fclose($source);
                }
            }
        }

        return new StoredSourceFile($fileName, $sha256, $bytes, $path, $localPath);
    }
}
