<?php

namespace Tests\Feature\Monitoring;

use App\Actions\Monitoring\CheckEtlRunsAction;
use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Monitoring\HealthStatus;
use App\Models\EtlRun;
use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use App\Support\DTOs\HealthCheckResult;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** V-03 / V-04: a failed, missing or stale scheduled import is a warning in the system health check (never a pass, never readiness-blocking). */
class EtlRunsHealthTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        $this->now = CarbonImmutable::parse('2026-12-04 12:00:00', 'UTC');
        $this->app->instance(Clock::class, new FixedClock($this->now));
        config(['reference_data.schedule.cosing.max_age_hours' => 192, 'reference_data.schedule.prices.max_age_hours' => 36]);
    }

    private function ran(EtlJob $job, EtlRunStatus $status, string $finishedAt, ?array $summary = null): void
    {
        EtlRun::factory()->create(['job' => $job, 'status' => $status, 'started_at' => $finishedAt, 'finished_at' => $finishedAt, 'summary' => $summary]);
    }

    private function check(): HealthCheckResult
    {
        return app(CheckEtlRunsAction::class)();
    }

    public function test_jobs_that_never_ran_are_a_warning_not_a_pass(): void
    {
        $result = $this->check();

        $this->assertSame(HealthStatus::Warning, $result->status);
        $this->assertStringContainsString('CosIng import has never run', $result->detail);
        $this->assertStringContainsString('Price sync (Sanad) has never run', $result->detail);
    }

    public function test_fresh_successful_runs_of_both_jobs_are_ok(): void
    {
        $this->ran(EtlJob::Cosing, EtlRunStatus::Succeeded, '2026-12-01 03:30:00');
        $this->ran(EtlJob::Prices, EtlRunStatus::Succeeded, '2026-12-04 04:10:00');

        $result = $this->check();

        $this->assertSame(HealthStatus::Ok, $result->status);
        $this->assertSame(7, $result->meta['prices_age_hours'], '04:10 to 12:00 is 7 whole hours');
    }

    public function test_a_stale_success_warns_with_the_age_and_the_limit(): void
    {
        $this->ran(EtlJob::Cosing, EtlRunStatus::Succeeded, '2026-11-20 03:30:00');
        $this->ran(EtlJob::Prices, EtlRunStatus::Succeeded, '2026-12-04 04:10:00');

        $result = $this->check();

        $this->assertSame(HealthStatus::Warning, $result->status);
        $this->assertStringContainsString('the limit is 192 h', $result->detail);
    }

    public function test_a_failure_after_the_last_success_warns(): void
    {
        $this->ran(EtlJob::Cosing, EtlRunStatus::Succeeded, '2026-12-01 03:30:00');
        $this->ran(EtlJob::Cosing, EtlRunStatus::Failed, '2026-12-03 03:30:00');
        $this->ran(EtlJob::Prices, EtlRunStatus::Succeeded, '2026-12-04 04:10:00');

        $result = $this->check();

        $this->assertSame(HealthStatus::Warning, $result->status);
        $this->assertStringContainsString('a run failed after it', $result->detail);
    }

    public function test_a_later_success_clears_the_failure(): void
    {
        $this->ran(EtlJob::Cosing, EtlRunStatus::Failed, '2026-11-30 03:30:00');
        $this->ran(EtlJob::Cosing, EtlRunStatus::Succeeded, '2026-12-03 03:30:00');
        $this->ran(EtlJob::Prices, EtlRunStatus::Succeeded, '2026-12-04 04:10:00');

        $this->assertSame(HealthStatus::Ok, $this->check()->status);
    }

    public function test_a_price_job_that_only_ever_skipped_is_not_configured_and_does_not_lower_an_ok(): void
    {
        $this->ran(EtlJob::Cosing, EtlRunStatus::Succeeded, '2026-12-01 03:30:00');
        $this->ran(EtlJob::Prices, EtlRunStatus::Skipped, '2026-12-04 04:10:00', ['skipped' => 'not_configured']);

        $result = $this->check();

        $this->assertSame(HealthStatus::NotConfigured, $result->status);
        $this->assertStringContainsString('not configured', $result->detail);
    }

    public function test_the_etl_check_is_part_of_the_report_and_never_blocks_readiness(): void
    {
        $this->getJson('/health/ready')->assertOk()->assertJsonPath('checks.etl', 'warning');
    }
}
