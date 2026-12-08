<?php

namespace App\Actions\Backup;

use App\Support\Backup\BackupRetentionPolicy;
use App\Support\Backup\BackupStore;
use App\Support\Clock\Clock;
use Carbon\CarbonImmutable;

/**
 * Deletes backups (file and manifest) that the retention policy no longer keeps (config backup.retention: daily 14, weekly 8, monthly 12; see
 * BackupRetentionPolicy). The newest backup and any backup with an unreadable manifest are always kept. Returns how many were deleted.
 */
final class PruneBackupsAction
{
    public function __construct(
        private readonly Clock $clock,
        private readonly BackupStore $store,
    ) {}

    public function __invoke(): int
    {
        $policy = BackupRetentionPolicy::fromConfig();
        if ($policy->keepsEverything()) {
            return 0;
        }

        $created = [];
        foreach ($this->store->files() as $path) {
            $manifest = $this->store->readManifest($path);
            if ($manifest !== null) {
                $created[$path] = CarbonImmutable::parse($manifest->createdAt);
            }
        }

        $keep = array_flip($policy->keep($created, $this->clock->now()));
        $pruned = 0;
        foreach (array_keys($created) as $path) {
            if (isset($keep[$path])) {
                continue;
            }

            @unlink($path);
            @unlink($this->store->manifestPath($path));
            $pruned++;
        }

        return $pruned;
    }
}
