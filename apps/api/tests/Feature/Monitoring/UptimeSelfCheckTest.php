<?php

namespace Tests\Feature\Monitoring;

use App\Support\Monitoring\ErrorReporter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;
use Throwable;

/** V-04: the scheduled self-check command. */
class UptimeSelfCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_scheduled_every_configured_minutes(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command, 'monitoring:self-check'));

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events->first()->expression);
    }

    public function test_a_healthy_run_exits_zero_logs_info_and_stores_the_result_for_the_screen(): void
    {
        Log::spy();

        $this->artisan('monitoring:self-check')->assertExitCode(0);

        Log::shouldHaveReceived('warning')->once();   // no backup recorded yet: a warning, not a failure
        $stored = Cache::get('monitoring.last_self_check');
        $this->assertTrue($stored['ready']);
        $this->assertSame('warning', $stored['overall']);
    }

    public function test_json_output_is_the_public_report(): void
    {
        $this->artisan('monitoring:self-check --json')
            ->expectsOutputToContain('"ready":true')
            ->assertExitCode(0);
    }

    public function test_a_not_ready_run_exits_one_logs_an_error_and_calls_the_error_hook(): void
    {
        $this->app->useStoragePath(sys_get_temp_dir().'/fl-missing-storage-'.uniqid());
        Log::spy();
        $reported = [];
        $this->app->instance(ErrorReporter::class, new class($reported) implements ErrorReporter
        {
            public function __construct(public array &$seen) {}

            public function report(Throwable $exception): void
            {
                $this->seen[] = $exception->getMessage();
            }
        });

        $this->artisan('monitoring:self-check')->assertExitCode(1);

        Log::shouldHaveReceived('error')->once();
        $this->assertSame(['uptime.self_check.not_ready'], $reported);
        $this->assertFalse(Cache::get('monitoring.last_self_check')['ready']);
    }

    public function test_the_screen_shows_the_last_self_check_once_it_ran(): void
    {
        $this->artisan('monitoring:self-check')->assertExitCode(0);

        $this->get('/system/health')->assertInertia(fn ($page) => $page->where('lastSelfCheck.ready', true));
    }
}
