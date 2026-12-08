<?php

namespace Tests\Unit;

use App\Support\Backup\BackupRetentionPolicy;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** CL-2: the pure grandfather-father-son rule, hand-computed against a fixed "now" (2026-12-08, a Tuesday). */
class BackupRetentionPolicyTest extends TestCase
{
    private function at(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day.' 02:00:00', 'UTC');
    }

    public function test_the_daily_window_is_exactly_n_calendar_days_including_today(): void
    {
        $policy = new BackupRetentionPolicy(14, 0, 0);
        $created = ['a' => $this->at('2026-12-08'), 'b' => $this->at('2026-11-25'), 'c' => $this->at('2026-11-24')];

        // 14 days back from 12-08 inclusive = 11-25..12-08. The newest ('a') is always kept; 'c' (11-24) is the 15th day: out.
        $this->assertEqualsCanonicalizing(['a', 'b'], $policy->keep($created, $this->at('2026-12-08')));
    }

    public function test_two_backups_of_one_day_keep_only_the_newest(): void
    {
        $policy = new BackupRetentionPolicy(14, 0, 0);
        $created = ['late' => CarbonImmutable::parse('2026-12-01 23:00:00', 'UTC'), 'early' => CarbonImmutable::parse('2026-12-01 02:00:00', 'UTC'), 'today' => $this->at('2026-12-08')];

        $this->assertEqualsCanonicalizing(['today', 'late'], $policy->keep($created, $this->at('2026-12-08')));
    }

    public function test_the_monthly_window_is_twelve_calendar_months_including_this_one(): void
    {
        $policy = new BackupRetentionPolicy(0, 0, 12);
        $created = ['now' => $this->at('2026-12-08'), 'jan' => $this->at('2026-01-31'), 'dec25' => $this->at('2025-12-31')];

        // Window = 2026-01 .. 2026-12; 2025-12 is the 13th month back.
        $this->assertEqualsCanonicalizing(['now', 'jan'], $policy->keep($created, $this->at('2026-12-08')));
    }

    public function test_the_weekly_window_starts_on_monday_and_counts_the_current_week(): void
    {
        $policy = new BackupRetentionPolicy(0, 8, 0);
        // Week starts: 12-07 (1), 11-30, 11-23, 11-16, 11-09, 11-02, 10-26, 10-19 (8th). 10-18 (Sunday) belongs to the week of 10-12: out.
        $created = ['now' => $this->at('2026-12-08'), 'oldest' => $this->at('2026-10-19'), 'sunday' => $this->at('2026-10-18')];

        $this->assertEqualsCanonicalizing(['now', 'oldest'], $policy->keep($created, $this->at('2026-12-08')));
    }

    public function test_nothing_to_keep_and_everything_off(): void
    {
        $this->assertSame([], (new BackupRetentionPolicy(14, 8, 12))->keep([], $this->at('2026-12-08')));
        $this->assertTrue((new BackupRetentionPolicy(0, 0, 0))->keepsEverything());
        $this->assertFalse((new BackupRetentionPolicy(1, 0, 0))->keepsEverything());
    }
}
