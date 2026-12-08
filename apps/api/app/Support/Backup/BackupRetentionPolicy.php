<?php

namespace App\Support\Backup;

use Carbon\CarbonImmutable;

/**
 * Grandfather-father-son retention (CL-2, OWNER-DECISIONS item 10): the newest backup of each of the last `daily` calendar days, of each of the
 * last `weekly` ISO weeks (Monday start) and of each of the last `monthly` calendar months is kept (all UTC, counted back from `$now`, the current
 * day / week / month included). The newest backup overall is always kept. A count of 0 turns that tier off; all three 0 keeps everything.
 * Pure: it never reads the clock or the disk.
 */
final class BackupRetentionPolicy
{
    public function __construct(public readonly int $daily, public readonly int $weekly, public readonly int $monthly) {}

    public static function fromConfig(): self
    {
        return new self(
            max(0, (int) config('backup.retention.daily')),
            max(0, (int) config('backup.retention.weekly')),
            max(0, (int) config('backup.retention.monthly')),
        );
    }

    public function keepsEverything(): bool
    {
        return $this->daily === 0 && $this->weekly === 0 && $this->monthly === 0;
    }

    /**
     * @param  array<string, CarbonImmutable>  $created  backup path => creation time
     * @return list<string> the paths to KEEP
     */
    public function keep(array $created, CarbonImmutable $now): array
    {
        if ($created === []) {
            return [];
        }

        $now = $now->utc();
        $newestFirst = $created;
        uasort($newestFirst, fn (CarbonImmutable $a, CarbonImmutable $b): int => $b <=> $a);

        $keep = [array_key_first($newestFirst)];
        $seen = [];
        foreach ($newestFirst as $path => $at) {
            $at = $at->utc();
            foreach ($this->buckets($at, $now) as $bucket) {
                // The first backup met in a bucket is its newest, because the list is newest first.
                if (! isset($seen[$bucket])) {
                    $seen[$bucket] = true;
                    $keep[] = $path;
                }
            }
        }

        return array_values(array_unique($keep));
    }

    /** @return list<string> the tier buckets this instant falls into, inside the tier windows */
    private function buckets(CarbonImmutable $at, CarbonImmutable $now): array
    {
        $buckets = [];

        if ($this->daily > 0 && $at->startOfDay() >= $now->startOfDay()->subDays($this->daily - 1)) {
            $buckets[] = 'd'.$at->format('Y-m-d');
        }
        if ($this->weekly > 0 && $at->startOfWeek() >= $now->startOfWeek()->subWeeks($this->weekly - 1)) {
            $buckets[] = 'w'.$at->startOfWeek()->format('Y-m-d');
        }
        if ($this->monthly > 0 && $at->startOfMonth() >= $now->startOfMonth()->subMonthsNoOverflow($this->monthly - 1)) {
            $buckets[] = 'm'.$at->format('Y-m');
        }

        return $buckets;
    }
}
