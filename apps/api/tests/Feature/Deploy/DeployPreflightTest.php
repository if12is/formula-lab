<?php

namespace Tests\Feature\Deploy;

use App\Actions\Deploy\ScanMigrationAction;
use App\Enums\Backup\BackupRunKind;
use App\Enums\Backup\BackupRunStatus;
use App\Models\BackupRun;
use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** V-05: `deploy:preflight` refuses pending destructive migrations without an approval marker (and a stale backup when one is required). */
class DeployPreflightTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/fl-preflight-'.uniqid();
        File::makeDirectory($this->directory);
        app(Migrator::class)->path($this->directory);

        $this->now = CarbonImmutable::parse('2026-12-04 12:00:00', 'UTC');
        $this->app->instance(Clock::class, new FixedClock($this->now));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function migration(string $name, string $up, string $down = 'Schema::dropIfExists("things");', string $extra = ''): string
    {
        $path = $this->directory.'/'.$name.'.php';
        file_put_contents($path, <<<PHP
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

{$extra}
return new class extends Migration
{
    public function up(): void
    {
        {$up}
    }

    public function down(): void
    {
        {$down}
    }
};
PHP);

        return $path;
    }

    private function backupAt(string $finishedAt, BackupRunStatus $status = BackupRunStatus::Succeeded): void
    {
        BackupRun::factory()->create(['kind' => BackupRunKind::Backup, 'status' => $status, 'started_at' => $finishedAt, 'finished_at' => $finishedAt]);
    }

    public function test_nothing_pending_passes(): void
    {
        $this->artisan('deploy:preflight')->expectsOutputToContain(__('deploy.nothing_pending'))->assertExitCode(0);
    }

    public function test_a_pending_additive_migration_passes_even_though_its_down_drops_the_table(): void
    {
        $this->migration('2999_01_01_000001_create_things_table', 'Schema::create("things", function (Blueprint $t) { $t->id(); });');

        $this->artisan('deploy:preflight')
            ->expectsOutputToContain('2999_01_01_000001_create_things_table')
            ->expectsOutputToContain(__('deploy.passed'))
            ->assertExitCode(0);
    }

    public function test_a_pending_drop_column_without_a_marker_is_refused(): void
    {
        $this->migration('2999_01_01_000002_drop_note', 'Schema::table("formulas", function (Blueprint $t) { $t->dropColumn("note"); });', 'Schema::table("formulas", function (Blueprint $t) { $t->text("note")->nullable(); });');

        $this->artisan('deploy:preflight')
            ->expectsOutputToContain('2999_01_01_000002_drop_note')
            ->expectsOutputToContain(__('deploy.refused'))
            ->assertExitCode(1);
    }

    public function test_every_destructive_kind_is_detected(): void
    {
        $cases = [
            'drop_column' => '$t->dropColumn("a");',
            'drop_table' => 'Schema::dropIfExists("things");',
            'drop_index_or_constraint' => '$t->dropUnique("u");',
            'rename' => '$t->renameColumn("a", "b");',
            'change_column' => '$t->string("a", 10)->change();',
            'raw_destructive_sql' => 'DB::statement("TRUNCATE TABLE things");',
        ];

        foreach ($cases as $operation => $body) {
            $path = $this->migration('2999_02_01_00000'.array_search($operation, array_keys($cases)), $body);
            $scan = app(ScanMigrationAction::class)($path);

            $this->assertContains($operation, $scan->operations, $operation);
        }
    }

    public function test_a_commented_out_drop_and_the_down_method_are_not_findings(): void
    {
        $path = $this->migration(
            '2999_03_01_000001_safe',
            "// \$t->dropColumn('old');\n        /* Schema::dropIfExists('x'); */\n        Schema::table('formulas', function (Blueprint \$t) { \$t->string('extra')->nullable(); });",
            'Schema::table("formulas", function (Blueprint $t) { $t->dropColumn("extra"); });',
        );

        $scan = app(ScanMigrationAction::class)($path);

        $this->assertFalse($scan->isDestructive());
    }

    public function test_a_drop_inside_a_string_with_braces_before_it_is_still_found_in_up(): void
    {
        $path = $this->migration('2999_03_01_000002_braces', 'DB::statement("select \'{\'"); Schema::table("a", function (Blueprint $t) { $t->dropColumn("z"); });');

        $this->assertSame(['drop_column'], app(ScanMigrationAction::class)($path)->operations);
    }

    public function test_a_marker_with_a_reason_lets_it_through_but_needs_a_fresh_backup(): void
    {
        $this->migration('2999_01_01_000003_drop_old', 'Schema::table("formulas", function (Blueprint $t) { $t->dropColumn("old"); });', 'Schema::table("formulas", function (Blueprint $t) { $t->text("old")->nullable(); });', '// deploy:destructive-approved column unused since release 12, data exported');

        // No backup at all: refused for the backup, not for the marker.
        $this->artisan('deploy:preflight')
            ->expectsOutputToContain(__('deploy.backup_none'))
            ->assertExitCode(1);

        // A backup older than the one-hour deploy limit.
        $this->backupAt('2026-12-04 10:00:00');
        $this->artisan('deploy:preflight')->expectsOutputToContain(__('deploy.backup_stale', ['minutes' => 120, 'max' => 1]))->assertExitCode(1);

        // A backup 30 minutes old.
        $this->backupAt('2026-12-04 11:30:00');
        $this->artisan('deploy:preflight')
            ->expectsOutputToContain('column unused since release 12, data exported')
            ->expectsOutputToContain(__('deploy.passed'))
            ->assertExitCode(0);
    }

    public function test_a_marker_without_a_reason_is_refused(): void
    {
        $this->migration('2999_01_01_000004_rubber_stamp', 'Schema::table("formulas", function (Blueprint $t) { $t->dropColumn("old"); });', 'Schema::table("formulas", function (Blueprint $t) { $t->text("old")->nullable(); });', '// deploy:destructive-approved');
        $this->backupAt('2026-12-04 11:50:00');

        $this->artisan('deploy:preflight')->assertExitCode(1);
    }

    public function test_the_marker_reason_keeps_arabic_text_intact(): void
    {
        $path = $this->migration('2999_01_01_000005_arabic', '$t->dropColumn("old");', 'Schema::dropIfExists("x");', '// deploy:destructive-approved العمود قديم ومصدّر');

        $this->assertSame('العمود قديم ومصدّر', app(ScanMigrationAction::class)($path)->markerReason);
    }

    public function test_require_backup_demands_a_fresh_backup_for_any_pending_migration(): void
    {
        $this->migration('2999_01_01_000006_create_other', 'Schema::create("others", function (Blueprint $t) { $t->id(); });');

        $this->artisan('deploy:preflight')->assertExitCode(0);
        $this->artisan('deploy:preflight --require-backup')->expectsOutputToContain(__('deploy.backup_none'))->assertExitCode(1);

        $this->backupAt('2026-12-04 11:59:00');
        $this->backupAt('2026-12-04 11:59:30', BackupRunStatus::Failed);
        $this->artisan('deploy:preflight --require-backup')->assertExitCode(0);
    }

    public function test_require_backup_with_nothing_pending_passes(): void
    {
        $this->artisan('deploy:preflight --require-backup')->assertExitCode(0);
    }

    public function test_json_output_carries_the_verdict_for_the_pipeline(): void
    {
        $this->migration('2999_01_01_000007_drop_it', '$t->dropColumn("old");');

        $exit = Artisan::call('deploy:preflight', ['--json' => true]);
        $verdict = json_decode(Artisan::output(), true);

        $this->assertSame(1, $exit);
        $this->assertFalse($verdict['passed']);
        $this->assertSame(['2999_01_01_000007_drop_it'], $verdict['pending']);
        $this->assertSame(['drop_column'], $verdict['blocked'][0]['operations']);
    }

    public function test_a_fresh_install_skips_the_scan_because_nothing_can_be_lost(): void
    {
        $this->migration('2999_01_01_000008_drop_old', '$t->dropColumn("old");');
        DB::table('migrations')->delete();

        $this->artisan('deploy:preflight')->expectsOutputToContain(__('deploy.fresh_install'))->assertExitCode(0);
    }

    public function test_the_current_pending_set_of_the_real_migrations_directory_is_empty_after_migrating(): void
    {
        // RefreshDatabase has migrated everything in database/migrations: the real directory contributes nothing pending.
        $this->artisan('deploy:preflight --json')->expectsOutputToContain('"pending":[]')->assertExitCode(0);
    }
}
