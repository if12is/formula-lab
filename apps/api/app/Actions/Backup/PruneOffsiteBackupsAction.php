<?php

namespace App\Actions\Backup;

use App\Support\Backup\BackupRetentionPolicy;
use App\Support\Backup\OffsiteStore;
use App\Support\Clock\Clock;
use Carbon\CarbonImmutable;

/**
 * The same retention as the local disk (daily 14, weekly 8, monthly 12; BackupRetentionPolicy) applied to the off-site copies. The newest copy and any copy whose
 * manifest cannot be read are always kept. Returns how many were deleted.
 */
final class PruneOffsiteBackupsAction
{
    public function __construct(private readonly Clock $clock, private readonly OffsiteStore $offsite) {}

    public function __invoke(): int
    {
        $policy = BackupRetentionPolicy::fromConfig();
        if ($policy->keepsEverything()) {
            return 0;
        }

        $disk = $this->offsite->disk();
        $created = [];
        foreach ($this->offsite->files() as $path) {
            $manifestPath = $this->offsite->manifestPath($path);
            $decoded = $disk->exists($manifestPath) ? json_decode((string) $disk->get($manifestPath), true) : null;
            $at = is_array($decoded) ? ($decoded['manifest']['created_at'] ?? null) : null;
            if (is_string($at)) {
                $created[$path] = CarbonImmutable::parse($at);
            }
        }

        $keep = array_flip($policy->keep($created, $this->clock->now()));
        $pruned = 0;
        foreach (array_keys($created) as $path) {
            if (isset($keep[$path])) {
                continue;
            }

            $disk->delete([$path, $this->offsite->manifestPath($path)]);
            $pruned++;
        }

        return $pruned;
    }
}
