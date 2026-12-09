<?php

namespace Tests\Feature\Backup;

use App\Actions\Backup\CopyBackupOffsiteAction;
use App\Actions\Backup\FetchOffsiteBackupAction;
use App\Actions\Backup\PruneOffsiteBackupsAction;
use App\Enums\Backup\BackupRunKind;
use App\Enums\Backup\BackupRunStatus;
use App\Exceptions\Domain\BackupException;
use App\Models\BackupRun;
use App\Services\Backup\BackupService;
use App\Support\Backup\BackupStore;
use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Mockery;
use Tests\Concerns\FakeDatabaseDriver;
use Tests\Concerns\PreparesBackups;
use Tests\TestCase;

/**
 * U-05 / U-10 (OWNER-DECISIONS item 10): the off-site copy on an S3-compatible disk. The disk is a faked one (`Storage::fake`, a local directory behind the same filesystem
 * contract the S3 adapter implements), so what is proved here is the copy, the check of what arrived, the 14/8/12 retention there and the recovery path, not the AWS SDK.
 */
class OffsiteBackupTest extends TestCase
{
    use PreparesBackups, RefreshDatabase;

    private FakeDatabaseDriver $driver;

    private FixedClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->prepareBackups();
        $this->clock = new FixedClock(CarbonImmutable::parse('2026-12-09 02:00:00', 'UTC'));
        $this->app->instance(Clock::class, $this->clock);
        Storage::fake('backup_offsite');
        config(['backup.offsite.enabled' => true, 'backup.offsite.disk' => 'backup_offsite', 'backup.offsite.prefix' => 'fl-backups']);
    }

    protected function tearDown(): void
    {
        $this->cleanBackups();
        Mockery::close();
        parent::tearDown();
    }

    public function test_the_off_site_copy_is_off_until_the_owner_turns_it_on(): void
    {
        config(['backup.offsite.enabled' => false]);

        $result = app(BackupService::class)->run();

        $this->assertFalse($result['offsite']['copied']);
        Storage::disk('backup_offsite')->assertDirectoryEmpty('/');
    }

    public function test_a_run_copies_the_encrypted_file_and_its_manifest_and_never_the_plaintext(): void
    {
        $result = app(BackupService::class)->run();
        $file = $result['manifest']->file;
        $disk = Storage::disk('backup_offsite');

        $this->assertTrue($result['offsite']['copied']);
        $disk->assertExists("fl-backups/{$file}");
        $disk->assertExists("fl-backups/{$file}.manifest.json");
        $this->assertSame(hash_file('sha256', $this->backupDirectory.'/'.$file), hash('sha256', $disk->get("fl-backups/{$file}")), 'the bytes are the local ones');
        $this->assertSame($result['manifest']->sha256, hash('sha256', $disk->get("fl-backups/{$file}")));
        $this->assertStringNotContainsString(substr($this->driver->dumpBytes, 0, 64), $disk->get("fl-backups/{$file}"), 'only ciphertext leaves the server');
        $this->assertSame(true, BackupRun::query()->sole()->detail['offsite']['copied']);
    }

    public function test_the_command_reports_the_off_site_copy(): void
    {
        $this->artisan('backup:run')->expectsOutputToContain(__('backup.command.offsite_copied'))->assertSuccessful();
    }

    public function test_the_same_14_8_12_retention_applies_to_the_off_site_copies(): void
    {
        $disk = Storage::disk('backup_offsite');
        $now = $this->clock->now();
        // One copy a day for 40 days plus one a month for 20 months, all with a signed-looking manifest carrying the creation time.
        $times = [];
        for ($day = 0; $day < 40; $day++) {
            $times[] = $now->subDays($day)->setTime(2, 0);
        }
        for ($month = 2; $month < 20; $month++) {
            $times[] = $now->subMonths($month)->startOfMonth()->setTime(2, 0);
        }
        foreach (array_unique(array_map(fn (CarbonImmutable $at): string => $at->toIso8601ZuluString(), $times)) as $at) {
            $name = 'fl-backup-'.CarbonImmutable::parse($at)->format('Ymd\THis\Z').BackupStore::EXTENSION;
            $disk->put("fl-backups/{$name}", 'x');
            $disk->put("fl-backups/{$name}.manifest.json", json_encode(['manifest' => ['created_at' => $at], 'mac' => 'm']));
        }
        $before = count($disk->files('fl-backups', false)) / 2;

        $pruned = app(PruneOffsiteBackupsAction::class)();

        $kept = array_values(array_filter($disk->files('fl-backups'), fn (string $p): bool => str_ends_with($p, BackupStore::EXTENSION)));
        $this->assertGreaterThan(0, $pruned);
        $this->assertSame($before, count($kept) + $pruned);
        $this->assertLessThanOrEqual(14 + 8 + 12, count($kept));
        $this->assertGreaterThanOrEqual(14, count($kept));
        $this->assertTrue($disk->exists('fl-backups/fl-backup-20261209T020000Z.flbak'), 'the newest is kept');
        foreach ($disk->files('fl-backups') as $path) {
            if (str_ends_with($path, BackupStore::MANIFEST_SUFFIX)) {
                $this->assertTrue($disk->exists(substr($path, 0, -strlen(BackupStore::MANIFEST_SUFFIX))), 'a manifest never outlives its file');
            }
        }
    }

    public function test_a_copy_that_arrives_different_is_removed_and_fails_the_backup_run_while_the_local_backup_stays(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('writeStream')->andReturn(true);
        $disk->shouldReceive('size')->andReturn(1);
        $disk->shouldReceive('delete')->atLeast()->once()->andReturn(true);
        Storage::set('backup_offsite', $disk);

        $this->assertThrowsException(BackupException::class, fn () => app(BackupService::class)->run());

        $this->assertCount(1, glob($this->backupDirectory.'/*'.BackupStore::EXTENSION), 'the local backup stays');
        $run = BackupRun::query()->sole();
        $this->assertSame(BackupRunKind::Backup, $run->kind);
        $this->assertSame(BackupRunStatus::Failed, $run->status);
        $this->assertStringContainsString('SHA-256', $run->failure_reason);
    }

    public function test_an_unreachable_off_site_disk_fails_the_run_with_a_translated_message(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('writeStream')->andThrow(new \RuntimeException('connection refused'));
        $disk->shouldReceive('delete')->andThrow(new \RuntimeException('connection refused'));
        Storage::set('backup_offsite', $disk);

        $this->assertThrowsException(BackupException::class, fn () => app(BackupService::class)->run(), __('exceptions.backup_offsite_failed', ['detail' => 'connection refused']));
        $this->assertSame(BackupRunStatus::Failed, BackupRun::query()->sole()->status);
    }

    public function test_recovery_on_a_fresh_server_fetches_verifies_and_restores_the_off_site_copy(): void
    {
        $manifest = app(BackupService::class)->run()['manifest'];
        // The server is lost: the local directory is gone, only the bucket and the key (from the password manager) remain.
        foreach (glob($this->backupDirectory.'/*') as $path) {
            unlink($path);
        }

        $local = app(FetchOffsiteBackupAction::class)();

        $this->assertSame($this->backupDirectory.'/'.$manifest->file, $local);
        $this->assertSame($manifest->sha256, hash_file('sha256', $local));
        $this->assertSame($manifest->file, app(BackupService::class)->verify()->file);
        $report = app(BackupService::class)->restore(null, 'fl_restore_offsite_test');
        $this->assertTrue($report->allMatch());
        $this->assertSame($this->driver->dumpBytes, $this->driver->restoredBytes[0], 'decrypted to the original dump with the key alone');
    }

    public function test_fetching_never_overwrites_a_local_file_and_says_when_the_bucket_is_empty(): void
    {
        $this->assertThrowsException(BackupException::class, fn () => app(FetchOffsiteBackupAction::class)(), __('exceptions.backup_offsite_none_found'));

        $manifest = app(BackupService::class)->run()['manifest'];

        $this->assertThrowsException(BackupException::class, fn () => app(FetchOffsiteBackupAction::class)($manifest->file), __('exceptions.backup_local_exists', ['file' => $manifest->file]));
        $this->assertThrowsException(BackupException::class, fn () => app(FetchOffsiteBackupAction::class)('fl-backup-19990101T000000Z.flbak'));
    }

    public function test_a_tampered_off_site_copy_is_caught_by_the_verification_after_fetching(): void
    {
        $manifest = app(BackupService::class)->run()['manifest'];
        foreach (glob($this->backupDirectory.'/*') as $path) {
            unlink($path);
        }
        $bytes = Storage::disk('backup_offsite')->get("fl-backups/{$manifest->file}");
        $bytes[intdiv(strlen($bytes), 2)] = chr(ord($bytes[intdiv(strlen($bytes), 2)]) ^ 1);
        Storage::disk('backup_offsite')->put("fl-backups/{$manifest->file}", $bytes);

        app(FetchOffsiteBackupAction::class)();

        $this->assertThrowsException(BackupException::class, fn () => app(BackupService::class)->verify());
        $this->assertSame([], $this->driver->created, 'nothing was restored');
    }

    public function test_the_fetch_command_copies_the_newest_backup_down(): void
    {
        $manifest = app(BackupService::class)->run()['manifest'];
        unlink($this->backupDirectory.'/'.$manifest->file);
        unlink($this->backupDirectory.'/'.$manifest->file.BackupStore::MANIFEST_SUFFIX);

        $this->artisan('backup:fetch-offsite')->expectsOutputToContain($manifest->file)->assertSuccessful();
        $this->assertFileExists($this->backupDirectory.'/'.$manifest->file);

        $this->artisan('backup:fetch-offsite', ['name' => $manifest->file])->assertFailed();
    }

    public function test_a_second_copy_of_the_same_backup_is_an_idempotent_overwrite_under_the_prefix(): void
    {
        $manifest = app(BackupService::class)->run()['manifest'];

        $this->assertSame('fl-backups/'.$manifest->file, app(CopyBackupOffsiteAction::class)($this->backupDirectory.'/'.$manifest->file), 'a second copy of the same file is an idempotent overwrite');
    }

    public function test_the_offsite_disk_builds_the_s3_adapter_from_env_driven_config_without_credentials_in_the_repo(): void
    {
        $this->assertSame('s3', config('filesystems.disks.backup_offsite.driver'));
        $this->assertTrue(class_exists(AwsS3V3Adapter::class));
        $this->assertFalse((bool) config('backup.offsite_enabled', false));

        config(['filesystems.disks.backup_offsite.key' => 'test-key', 'filesystems.disks.backup_offsite.secret' => 'test-secret',
            'filesystems.disks.backup_offsite.region' => 'us-east-1', 'filesystems.disks.backup_offsite.bucket' => 'test-bucket',
            'filesystems.disks.backup_offsite.endpoint' => 'http://127.0.0.1:9']);
        Storage::forgetDisk('backup_offsite');

        $this->assertInstanceOf(AwsS3V3Adapter::class, Storage::disk('backup_offsite')->getAdapter());
    }
}
