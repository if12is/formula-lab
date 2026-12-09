<?php

namespace Tests\Feature\License;

use App\Enums\License\LicenseStatus;
use App\Services\License\LicenseService;
use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use Carbon\CarbonImmutable;
use Tests\Concerns\IssuesTestLicenses;
use Tests\TestCase;

/**
 * U-09 clock guard (OWNER-DECISIONS 24): the install remembers the latest time it saw; a clock set back by more than 24 hours invalidates the offline licence
 * until it is verified online, up to 24 hours is tolerated. Time is injected (FixedClock), never read.
 */
class LicenseClockGuardTest extends TestCase
{
    use IssuesTestLicenses;

    protected bool $signedInAsOwner = false;

    private const SEEN = '2026-12-09T12:00:00Z';

    private function checkAt(string $time): LicenseStatus
    {
        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse($time)));

        return $this->app->make(LicenseService::class)->check()->status;
    }

    private function seenAt(): void
    {
        $this->installLicense($this->signedLicense('professional'));
        $this->assertSame(LicenseStatus::Valid, $this->checkAt(self::SEEN));
    }

    public function test_the_same_time_again_is_valid(): void
    {
        $this->seenAt();

        $this->assertSame(LicenseStatus::Valid, $this->checkAt(self::SEEN));
    }

    public function test_a_clock_set_back_23_hours_is_tolerated(): void
    {
        $this->seenAt();

        $this->assertSame(LicenseStatus::Valid, $this->checkAt('2026-12-08T13:00:00Z'));
    }

    public function test_a_clock_set_back_exactly_24_hours_is_tolerated_and_25_hours_is_not(): void
    {
        $this->seenAt();

        $this->assertSame(LicenseStatus::Valid, $this->checkAt('2026-12-08T12:00:00Z'));
        $this->assertSame(LicenseStatus::ClockRolledBack, $this->checkAt('2026-12-08T11:00:00Z'));
    }

    public function test_a_rolled_back_clock_stays_invalid_even_if_it_creeps_forward_but_stays_more_than_the_margin_behind(): void
    {
        $this->seenAt();

        $this->assertSame(LicenseStatus::ClockRolledBack, $this->checkAt('2026-12-01T00:00:00Z'));
        $this->assertSame(LicenseStatus::ClockRolledBack, $this->checkAt('2026-12-05T00:00:00Z'));
    }

    public function test_the_mark_moves_forward_so_the_margin_is_measured_from_the_latest_time_seen(): void
    {
        $this->seenAt();
        $this->assertSame(LicenseStatus::Valid, $this->checkAt('2026-12-10T12:00:00Z'));

        $this->assertSame(LicenseStatus::ClockRolledBack, $this->checkAt('2026-12-09T11:00:00Z'));
        $this->assertSame(LicenseStatus::Valid, $this->checkAt('2026-12-09T13:00:00Z'));
    }

    public function test_a_tolerated_set_back_does_not_lower_the_mark(): void
    {
        $this->seenAt();
        $this->assertSame(LicenseStatus::Valid, $this->checkAt('2026-12-08T13:00:00Z'));

        // 25 h behind the original mark, only 2 h behind the tolerated reading: still rolled back, because the mark did not follow the clock down.
        $this->assertSame(LicenseStatus::ClockRolledBack, $this->checkAt('2026-12-08T11:00:00Z'));
    }

    public function test_online_verification_clears_the_set_back(): void
    {
        $this->seenAt();
        $this->assertSame(LicenseStatus::ClockRolledBack, $this->checkAt('2026-12-01T00:00:00Z'));

        $this->app->make(LicenseService::class)->confirmOnlineTime(CarbonImmutable::parse('2026-12-01T00:00:00Z'));

        $this->assertSame(LicenseStatus::Valid, $this->checkAt('2026-12-01T00:00:00Z'));
    }

    public function test_the_margin_is_configurable(): void
    {
        config(['license.clock_tolerance_hours' => 1]);
        $this->seenAt();

        $this->assertSame(LicenseStatus::Valid, $this->checkAt('2026-12-09T11:00:00Z'));
        $this->assertSame(LicenseStatus::ClockRolledBack, $this->checkAt('2026-12-09T10:59:00Z'));
    }

    public function test_a_rolled_back_clock_removes_the_plan_when_enforced(): void
    {
        $this->seenAt();
        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse('2026-12-01T00:00:00Z')));

        $access = $this->app->make(LicenseService::class)->access();

        $this->assertFalse($access->fromLicense);
    }

    public function test_the_verifier_itself_reads_no_clock(): void
    {
        $source = (string) file_get_contents(app_path('Support/License/LicenseHighWaterMark.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(now\(\)|time\(\)|Carbon(Immutable)?::now)/', $source);
    }
}
