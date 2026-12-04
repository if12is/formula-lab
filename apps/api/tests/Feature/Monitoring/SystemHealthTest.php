<?php

namespace Tests\Feature\Monitoring;

use App\Actions\Monitoring\CheckBackupFreshnessAction;
use App\Actions\Monitoring\CheckQueueAction;
use App\Actions\Monitoring\CheckSanadSyncAction;
use App\Actions\Monitoring\CheckStorageAction;
use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Backup\BackupRunKind;
use App\Enums\Backup\BackupRunStatus;
use App\Enums\Monitoring\HealthStatus;
use App\Models\BackupRun;
use App\Models\SanadSyncCursor;
use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** V-04: each health check, the readiness verdict, the public probes and the operator screen. */
class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = CarbonImmutable::parse('2026-12-04 12:00:00', 'UTC');
        $this->app->instance(Clock::class, new FixedClock($this->now));
        config(['monitoring.health.backup_max_age_hours' => 36, 'monitoring.health.sanad_sync_max_age_minutes' => 180]);
    }

    private function backup(BackupRunStatus $status, string $finishedAt, BackupRunKind $kind = BackupRunKind::Backup): void
    {
        BackupRun::factory()->create(['kind' => $kind, 'status' => $status, 'started_at' => $finishedAt, 'finished_at' => $finishedAt]);
    }

    public function test_backup_check_warns_when_no_backup_was_ever_recorded(): void
    {
        $result = app(CheckBackupFreshnessAction::class)();

        $this->assertSame(HealthStatus::Warning, $result->status);
        $this->assertSame(__('system_health.backup.none'), $result->detail);
    }

    public function test_backup_check_is_ok_for_a_recent_success_and_ignores_verify_runs(): void
    {
        $this->backup(BackupRunStatus::Succeeded, '2026-12-04 02:00:00');
        $this->backup(BackupRunStatus::Failed, '2026-12-04 11:00:00', BackupRunKind::Verify);

        $result = app(CheckBackupFreshnessAction::class)();

        $this->assertSame(HealthStatus::Ok, $result->status);
        $this->assertSame(600, $result->meta['age_minutes']);
    }

    public function test_backup_check_warns_when_the_newest_success_is_older_than_the_limit(): void
    {
        // 2026-12-02 23:00 to 2026-12-04 12:00 is 37 h, one hour over the 36 h limit.
        $this->backup(BackupRunStatus::Succeeded, '2026-12-02 23:00:00');

        $result = app(CheckBackupFreshnessAction::class)();

        $this->assertSame(HealthStatus::Warning, $result->status);
        $this->assertSame(2220, $result->meta['age_minutes']);
    }

    public function test_backup_check_calls_out_a_failed_attempt_after_the_last_success(): void
    {
        $this->backup(BackupRunStatus::Succeeded, '2026-12-03 02:00:00');
        $this->backup(BackupRunStatus::Failed, '2026-12-04 02:00:00');

        $result = app(CheckBackupFreshnessAction::class)();

        $this->assertSame(HealthStatus::Warning, $result->status);
        $this->assertSame(__('system_health.backup.failed_since', ['hours' => 34]), $result->detail);
    }

    public function test_sanad_check_is_not_configured_until_address_and_token_exist(): void
    {
        config(['sanad.client.base_url' => null, 'sanad.client.token' => null]);

        $this->assertSame(HealthStatus::NotConfigured, app(CheckSanadSyncAction::class)()->status);

        config(['sanad.client.base_url' => 'http://sanad.test', 'sanad.client.token' => null]);

        $this->assertSame(HealthStatus::NotConfigured, app(CheckSanadSyncAction::class)()->status);
    }

    public function test_sanad_check_covers_never_ok_stale_and_failed(): void
    {
        config(['sanad.client.base_url' => 'http://sanad.test', 'sanad.client.token' => 'x']);

        $this->assertSame(__('system_health.sanad_sync.never'), app(CheckSanadSyncAction::class)()->detail);

        $cursor = SanadSyncCursor::query()->create(['tenant_id' => app(EnsureDefaultTenantAction::class)()->getKey(), 'entity' => 'purchase', 'last_synced_at' => $this->now->subMinutes(60), 'last_status' => 'ok']);
        $this->assertSame(HealthStatus::Ok, app(CheckSanadSyncAction::class)()->status);

        $cursor->forceFill(['last_status' => 'failed'])->save();
        $this->assertSame(HealthStatus::Warning, app(CheckSanadSyncAction::class)()->status);

        $cursor->forceFill(['last_status' => 'ok', 'last_synced_at' => $this->now->subMinutes(181)])->save();
        $stale = app(CheckSanadSyncAction::class)();
        $this->assertSame(HealthStatus::Warning, $stale->status);
        $this->assertSame(181, $stale->meta['age_minutes']);
    }

    public function test_queue_check_reports_inline_mode_as_not_configured_and_database_queue_as_ok(): void
    {
        config(['queue.default' => 'sync']);
        $this->assertSame(HealthStatus::NotConfigured, app(CheckQueueAction::class)()->status);

        config(['queue.default' => 'database']);
        $result = app(CheckQueueAction::class)();
        $this->assertSame(HealthStatus::Ok, $result->status);
        $this->assertSame(0, $result->meta['pending']);
    }

    public function test_queue_check_warns_on_failed_jobs(): void
    {
        config(['queue.default' => 'database']);
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $this->now]);

        $result = app(CheckQueueAction::class)();

        $this->assertSame(HealthStatus::Warning, $result->status);
        $this->assertSame(1, $result->meta['failed']);
    }

    public function test_storage_check_passes_and_leaves_no_probe_file_behind(): void
    {
        $result = app(CheckStorageAction::class)();

        $this->assertSame(HealthStatus::Ok, $result->status);
        $this->assertSame([], glob(storage_path('framework').'/.health-probe-*'));
    }

    public function test_storage_check_warns_below_the_configured_free_space_floor(): void
    {
        config(['monitoring.health.storage_min_free_mb' => PHP_INT_MAX]);

        $this->assertSame(HealthStatus::Warning, app(CheckStorageAction::class)()->status);
    }

    public function test_liveness_answers_without_touching_anything(): void
    {
        $this->getJson('/health/live')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_readiness_is_200_with_statuses_only_and_a_request_id_header(): void
    {
        $response = $this->getJson('/health/ready');

        $response->assertOk()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.storage', 'ok')
            ->assertJsonStructure(['status', 'ready', 'checks' => ['database', 'queue', 'storage', 'backup', 'sanad_sync', 'etl']]);
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
        // A public probe shows no detail text, no timestamps, no counts.
        $this->assertStringNotContainsString('age_minutes', $response->getContent());
        $this->assertStringNotContainsString(__('system_health.backup.none'), $response->getContent());
        // Warnings (no backup yet) do not make the app unready.
        $response->assertJsonPath('checks.backup', 'warning')->assertJsonPath('status', 'warning');
    }

    public function test_readiness_is_503_when_a_critical_check_fails(): void
    {
        $this->app->useStoragePath(sys_get_temp_dir().'/fl-missing-storage-'.uniqid());

        $this->getJson('/health/ready')->assertStatus(503)->assertJsonPath('ready', false)->assertJsonPath('checks.storage', 'failing');
        $this->getJson('/health/live')->assertOk();
    }

    public function test_a_failing_check_that_is_not_critical_leaves_the_app_ready(): void
    {
        $this->app->useStoragePath(sys_get_temp_dir().'/fl-missing-storage-'.uniqid());
        config(['monitoring.health.critical' => ['database']]);

        $this->getJson('/health/ready')->assertOk()->assertJsonPath('ready', true)->assertJsonPath('status', 'failing');
    }

    public function test_a_caller_supplied_request_id_is_echoed_and_a_bad_one_is_replaced(): void
    {
        $this->getJson('/health/live', ['X-Request-Id' => 'req-abc-12345'])->assertHeader('X-Request-Id', 'req-abc-12345');

        $replaced = $this->getJson('/health/live', ['X-Request-Id' => 'bad id with spaces'])->headers->get('X-Request-Id');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $replaced);
    }

    public function test_the_health_screen_renders_the_report_with_details_and_the_probe_urls(): void
    {
        $this->get('/system/health')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/Health')
                ->where('report.checks.0.key', 'database')
                ->where('report.ready', true)
                ->where('lastSelfCheck', null)
                ->where('criticalKeys', ['database', 'queue', 'storage'])
                ->where('urls.ready', '/health/ready')
                ->has('report.checks', 6));
    }
}
