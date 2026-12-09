<?php

namespace Tests\Feature\Backup;

use App\Actions\Backup\CreateBackupAction;
use App\Actions\Backup\PruneBackupsAction;
use App\Actions\Backup\RestoreBackupAction;
use App\Actions\Backup\VerifyBackupAction;
use App\Exceptions\Domain\BackupException;
use App\Support\Backup\BackupStore;
use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use Carbon\CarbonImmutable;
use Tests\Concerns\FakeDatabaseDriver;
use Tests\Concerns\PreparesBackups;
use Tests\TestCase;

/** U-05 / U-10: the backup file, its manifest, verification, the restore guards and retention (fake pg_dump, fake clock, temp directory). */
class BackupActionsTest extends TestCase
{
    use PreparesBackups;

    private FakeDatabaseDriver $driver;

    private FixedClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = $this->prepareBackups();
        $this->clock = new FixedClock(CarbonImmutable::parse('2026-11-24 02:00:00', 'UTC'));
        $this->app->instance(Clock::class, $this->clock);
    }

    protected function tearDown(): void
    {
        $this->cleanBackups();
        parent::tearDown();
    }

    private function backup(): string
    {
        $manifest = app(CreateBackupAction::class)('source_db');

        return app(BackupStore::class)->pathFor($manifest->file);
    }

    public function test_a_backup_is_an_encrypted_file_with_a_sha256_manifest_next_to_it(): void
    {
        $path = $this->backup();
        $manifest = app(BackupStore::class)->readManifest($path);

        $this->assertSame('fl-backup-20261124T020000Z.flbak', basename($path));
        $this->assertSame(hash_file('sha256', $path), $manifest->sha256);
        $this->assertSame(filesize($path), $manifest->encryptedBytes);
        $this->assertSame(strlen($this->driver->dumpBytes), $manifest->plainBytes);
        $this->assertSame(['audit_log' => 10, 'formulas' => 3], $manifest->tables);
        $this->assertSame('source_db', $manifest->database);
        $this->assertFileExists($path.'.manifest.json');
        $this->assertStringNotContainsString(substr($this->driver->dumpBytes, 1000, 64), (string) file_get_contents($path));
        $this->assertSame([], glob($this->backupDirectory.'/.partial-*') ?: []);
    }

    public function test_a_failed_dump_leaves_no_file_behind(): void
    {
        $this->driver->failDump = true;

        $this->assertThrowsException(BackupException::class, fn () => $this->backup(), 'connection refused');
        $this->assertSame([], array_diff(scandir($this->backupDirectory), ['.', '..']));
    }

    public function test_verification_passes_for_an_untouched_backup(): void
    {
        $manifest = app(VerifyBackupAction::class)($this->backup());

        $this->assertSame(strlen($this->driver->dumpBytes), $manifest->plainBytes);
    }

    public function test_verification_detects_a_changed_backup_file(): void
    {
        $path = $this->backup();
        $this->flipByte($path);

        $this->assertThrowsException(BackupException::class, fn () => app(VerifyBackupAction::class)($path), __('exceptions.backup_hash_mismatch', ['file' => basename($path)]));
    }

    public function test_verification_detects_a_file_and_hash_rewritten_together_because_the_manifest_is_signed(): void
    {
        $path = $this->backup();
        $this->flipByte($path);
        $manifestPath = $path.'.manifest.json';
        $data = json_decode(file_get_contents($manifestPath), true);
        $data['manifest']['sha256'] = hash_file('sha256', $path);
        file_put_contents($manifestPath, json_encode($data));

        $this->assertThrowsException(BackupException::class, fn () => app(VerifyBackupAction::class)($path), __('exceptions.backup_manifest_invalid', ['file' => basename($path)]));
    }

    public function test_verification_detects_a_changed_row_count_in_the_manifest(): void
    {
        $path = $this->backup();
        $data = json_decode(file_get_contents($path.'.manifest.json'), true);
        $data['manifest']['tables']['formulas'] = 99;
        file_put_contents($path.'.manifest.json', json_encode($data));

        $this->assertThrowsException(BackupException::class, fn () => app(VerifyBackupAction::class)($path), __('exceptions.backup_manifest_invalid', ['file' => basename($path)]));
    }

    public function test_verification_needs_the_manifest_and_the_right_key(): void
    {
        $path = $this->backup();

        config(['backup.encryption_key' => base64_encode(str_repeat('z', 32))]);
        $this->assertThrowsException(BackupException::class, fn () => app(VerifyBackupAction::class)($path), __('exceptions.backup_manifest_invalid', ['file' => basename($path)]));

        config(['backup.encryption_key' => null]);
        $this->assertThrowsException(BackupException::class, fn () => app(VerifyBackupAction::class)($path), __('exceptions.backup_key_missing'));

        config(['backup.encryption_key' => base64_encode(str_repeat('k', 32))]);
        unlink($path.'.manifest.json');
        $this->assertThrowsException(BackupException::class, fn () => app(VerifyBackupAction::class)($path), __('exceptions.backup_manifest_missing', ['file' => basename($path)]));
    }

    public function test_a_restore_decrypts_into_a_new_database_and_reports_matching_counts(): void
    {
        $path = $this->backup();

        $report = app(RestoreBackupAction::class)($path, 'scratch_one');

        $this->assertTrue($report->allMatch());
        $this->assertSame(['scratch_one'], $this->driver->created);
        $this->assertSame([$this->driver->dumpBytes], $this->driver->restoredBytes);
        $this->assertSame([['table' => 'audit_log', 'expected' => 10, 'actual' => 10, 'matches' => true], ['table' => 'formulas', 'expected' => 3, 'actual' => 3, 'matches' => true]], $report->tables);
        $this->assertSame([], glob($this->backupDirectory.'/.restore-*') ?: [], 'the decrypted dump must not stay on disk');
    }

    public function test_a_restore_reports_a_row_count_that_differs_from_the_manifest(): void
    {
        $path = $this->backup();
        $this->driver->restoredCounts = ['formulas' => 2, 'audit_log' => 10];

        $report = app(RestoreBackupAction::class)($path, 'scratch_one');

        $this->assertFalse($report->allMatch());
        $this->assertSame(['table' => 'formulas', 'expected' => 3, 'actual' => 2, 'matches' => false], $report->tables[1]);
    }

    public function test_a_restore_never_touches_the_live_or_source_database(): void
    {
        $path = $this->backup();
        $live = (string) config('database.connections.'.config('database.default').'.database');
        $this->driver->databases = [$live];

        foreach ([$live, strtoupper($live), 'source_db'] as $name) {
            $this->assertThrowsException(BackupException::class, fn () => app(RestoreBackupAction::class)($path, $name), __('exceptions.backup_live_database_guard', ['database' => $name]));
        }

        $this->assertSame([], $this->driver->created);
        $this->assertSame([], $this->driver->dropped);
    }

    public function test_a_restore_refuses_an_existing_database_and_an_unsafe_name(): void
    {
        $path = $this->backup();
        $this->driver->databases = ['already_here'];

        $this->assertThrowsException(BackupException::class, fn () => app(RestoreBackupAction::class)($path, 'already_here'), __('exceptions.backup_target_exists', ['database' => 'already_here']));
        foreach (['bad name', 'x"; drop database y; --', '1abc', ''] as $name) {
            $this->assertThrowsException(BackupException::class, fn () => app(RestoreBackupAction::class)($path, $name), __('exceptions.backup_invalid_database_name', ['database' => $name]));
        }

        $this->assertSame([], $this->driver->created);
        $this->assertSame([], $this->driver->dropped);
    }

    public function test_a_tampered_backup_is_rejected_before_any_database_is_created(): void
    {
        $path = $this->backup();
        $this->flipByte($path);

        $this->assertThrowsException(BackupException::class, fn () => app(RestoreBackupAction::class)($path, 'scratch_one'));

        $this->assertSame([], $this->driver->created);
        $this->assertSame([], $this->driver->restoredBytes);
    }

    public function test_a_failed_load_drops_the_half_restored_database_it_created(): void
    {
        $path = $this->backup();
        $this->driver->failRestore = true;

        $this->assertThrowsException(BackupException::class, fn () => app(RestoreBackupAction::class)($path, 'scratch_one'), 'syntax error');

        $this->assertSame(['scratch_one'], $this->driver->dropped);
        $this->assertSame([], glob($this->backupDirectory.'/.restore-*') ?: []);
    }

    /** Writes one backup per given UTC day (02:00) and returns day => path. @param list<string> $days */
    private function backupsOn(array $days): array
    {
        $store = app(BackupStore::class);
        $paths = [];
        foreach ($days as $day) {
            $this->clock->advanceTo(CarbonImmutable::parse("{$day} 02:00:00", 'UTC'));
            $paths[$day] = $store->pathFor(app(CreateBackupAction::class)('source_db')->file);
        }

        return $paths;
    }

    public function test_pruning_removes_backups_no_tier_keeps_and_keeps_the_newest(): void
    {
        // Today is 2026-11-24 (Tuesday). Daily window: 11-11..11-24. Weekly: weeks starting 2026-10-05 .. 2026-11-23. Monthly: 2025-12 .. 2026-11.
        $paths = $this->backupsOn(['2025-10-15', '2026-09-01', '2026-11-01', '2026-11-20']);
        $this->clock->advanceTo(CarbonImmutable::parse('2026-11-24 02:00:00', 'UTC'));

        // 2025-10-15: older than 12 months, its week is far out, its day is out: the only one pruned.
        // 2026-09-01: the newest of September (monthly tier keeps it). 2026-11-01: newest of its week? it is a Sunday, week of 10-26: inside 8 weeks. 2026-11-20: daily.
        $this->assertSame(1, app(PruneBackupsAction::class)());

        $this->assertFileDoesNotExist($paths['2025-10-15']);
        $this->assertFileDoesNotExist($paths['2025-10-15'].'.manifest.json');
        $this->assertFileExists($paths['2026-09-01']);
        $this->assertFileExists($paths['2026-11-01']);
        $this->assertFileExists($paths['2026-11-20']);
    }

    public function test_daily_weekly_and_monthly_tiers_each_keep_the_newest_backup_of_their_bucket(): void
    {
        // Now = 2026-12-08 (Tuesday). Daily window 11-25..12-08; weekly window = weeks starting 10-19..12-07; monthly window 2026-01..2026-12.
        $days = [
            '2026-12-08', '2026-12-07', '2026-12-06', '2026-12-05', '2026-12-04', '2026-12-03', '2026-12-02', '2026-12-01',   // 8 daily
            '2026-11-30', '2026-11-29', '2026-11-28', '2026-11-27', '2026-11-26', '2026-11-25',                               // 6 more daily (14 days total)
            '2026-11-24', '2026-11-23',   // 11-24 (Tue) and 11-23 (Mon) share the week of 11-23
            '2026-11-17', '2026-11-16',   // Tue/Mon of week 11-16
            '2026-10-20', '2026-10-19',   // week of 10-19: the oldest week in the window
            '2026-10-14', '2026-10-13',   // week of 10-12: outside 8 weeks, in October (monthly)
            '2025-12-31', '2025-12-01',   // Dec 2025: outside the 12 months (window starts 2026-01)
        ];
        $paths = $this->backupsOn($days);
        $this->clock->advanceTo(CarbonImmutable::parse('2026-12-08 12:00:00', 'UTC'));

        $pruned = app(PruneBackupsAction::class)();

        $kept = array_keys(array_filter($paths, 'file_exists'));
        // Daily: 12-08 .. 11-25 (14 days). Weekly = the newest of each week: week 11-23 -> 11-29, week 11-30 -> 12-06 (both already daily), week 11-16 -> 11-17,
        // week 10-19 -> 10-20. Monthly = newest of each month in the window: Dec 12-08, Nov 11-30, Oct 10-20 (all already kept). So 11-24 and 11-23 (not the newest
        // of their week, outside the daily window) go, as do 11-16, 10-19, 10-14, 10-13 and the two December-2025 backups: 8 pruned.
        $this->assertEqualsCanonicalizing([...array_slice($days, 0, 14), '2026-11-17', '2026-10-20'], $kept);
        $this->assertSame(8, $pruned);
    }

    public function test_pruning_always_keeps_the_newest_backup_even_when_it_is_old(): void
    {
        $path = $this->backup();
        $this->clock->advanceTo(CarbonImmutable::parse('2027-06-01', 'UTC'));

        $this->assertSame(0, app(PruneBackupsAction::class)());
        $this->assertFileExists($path);
    }

    public function test_pruning_is_off_with_every_tier_at_zero_and_skips_unreadable_manifests(): void
    {
        $store = app(BackupStore::class);
        $this->clock->advanceTo(CarbonImmutable::parse('2024-01-01', 'UTC'));
        $old = $store->pathFor(app(CreateBackupAction::class)('source_db')->file);
        $this->clock->advanceTo(CarbonImmutable::parse('2026-11-20', 'UTC'));
        $this->backup();
        $this->clock->advanceTo(CarbonImmutable::parse('2026-11-24', 'UTC'));

        config(['backup.retention' => ['daily' => 0, 'weekly' => 0, 'monthly' => 0]]);
        $this->assertSame(0, app(PruneBackupsAction::class)());
        $this->assertFileExists($old);

        config(['backup.retention' => ['daily' => 14, 'weekly' => 8, 'monthly' => 12]]);
        file_put_contents($old.'.manifest.json', 'not json');
        $this->assertSame(0, app(PruneBackupsAction::class)());
        $this->assertFileExists($old);
    }

    public function test_the_shipped_retention_is_14_daily_8_weekly_12_monthly(): void
    {
        $shipped = (require config_path('backup.php'))['retention'];

        $this->assertSame(['daily' => 14, 'weekly' => 8, 'monthly' => 12], $shipped);
        $this->assertSame('backup_offsite', (require config_path('backup.php'))['offsite']['disk']);
        $this->assertSame('s3', (require config_path('filesystems.php'))['disks']['backup_offsite']['driver']);
        $this->assertFalse((require config_path('backup.php'))['offsite']['enabled'], 'the off-site copy is off until the owner supplies a bucket and the S3 package');
    }

    public function test_the_store_resolves_the_newest_backup_by_default_and_complains_when_there_is_none(): void
    {
        $store = app(BackupStore::class);
        $this->assertThrowsException(BackupException::class, fn () => $store->resolve(null), __('exceptions.backup_none_found', ['directory' => $this->backupDirectory]));

        $this->backup();
        $this->clock->advanceTo(CarbonImmutable::parse('2026-11-25 02:00:00', 'UTC'));
        $newest = $this->backup();

        $this->assertSame($newest, $store->resolve(null));
        $this->assertSame($newest, $store->resolve(basename($newest)));
        $this->assertThrowsException(BackupException::class, fn () => $store->resolve('nope.flbak'), 'nope.flbak');
    }
}
