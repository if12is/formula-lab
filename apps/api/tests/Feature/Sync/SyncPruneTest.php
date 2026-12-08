<?php

namespace Tests\Feature\Sync;

use App\Models\SyncChange;
use App\Models\Tenant;
use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;
use Tests\TestCase;

/** CL-2 (OWNER-DECISIONS item 8): sync:prune keeps 90 days of the change feed, with a fixed clock; nothing a returning device needs is deleted. */
class SyncPruneTest extends TestCase
{
    use RefreshDatabase;

    /** The desktop sync endpoint authenticates by the signed licence, with no signed-in account: the test makes its requests the same way. */
    protected bool $signedInAsOwner = false;

    private const NOW = '2026-12-08T12:00:00Z';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse(self::NOW)));
        DB::table('sync_changes')->delete();
    }

    /** Inserts one pointer recorded `$daysAgo` days before NOW (fixed clock: 2026-12-08T12:00Z) and returns its seq. */
    private function pointer(int $daysAgo, string $record, string $kind = 'row', string $op = 'upsert', ?string $tenant = null): int
    {
        return (int) DB::table('sync_changes')->insertGetId([
            'tenant_id' => $tenant,
            'kind' => $kind,
            'table_name' => $kind === 'row' ? 'prices' : null,
            'record_id' => $record,
            'op' => $kind === 'row' ? $op : null,
            'recorded_at' => CarbonImmutable::parse(self::NOW)->subDays($daysAgo)->toDateTimeString(),
        ], 'seq');
    }

    public function test_the_retention_ships_as_ninety_days_and_the_command_is_scheduled_daily(): void
    {
        $this->assertSame(90, (require config_path('sync.php'))['retention_days']);
        $event = collect(Schedule::events())->first(fn ($e) => str_contains((string) $e->command, 'sync:prune'));
        $this->assertNotNull($event);
        $this->assertSame('15 3 * * *', $event->expression);
    }

    public function test_old_superseded_pointers_go_and_the_newest_pointer_of_a_record_stays(): void
    {
        $a = (string) Str::uuid();
        $oldA = $this->pointer(120, $a);
        $midA = $this->pointer(100, $a);
        $newestA = $this->pointer(95, $a);

        $this->artisan('sync:prune')->assertSuccessful();

        $this->assertSame([$newestA], SyncChange::query()->orderBy('seq')->pluck('seq')->map(fn ($s) => (int) $s)->all());
        $this->assertNotContains($oldA, [$newestA]);
        $this->assertNotContains($midA, [$newestA]);
    }

    public function test_the_boundary_is_exactly_ninety_days_and_recent_rows_are_never_pruned(): void
    {
        $r = (string) Str::uuid();
        $exactly90 = $this->pointer(90, $r);   // recorded exactly at the cutoff: not older, kept
        $just = DB::table('sync_changes')->insertGetId([
            'kind' => 'row', 'table_name' => 'prices', 'record_id' => $r, 'op' => 'upsert',
            'recorded_at' => CarbonImmutable::parse(self::NOW)->subDays(90)->subSecond()->toDateTimeString(),
        ], 'seq');
        $recent = $this->pointer(89, $r);
        $today = $this->pointer(0, $r);

        $this->artisan('sync:prune')->assertSuccessful();

        $left = SyncChange::query()->orderBy('seq')->pluck('seq')->map(fn ($s) => (int) $s)->all();
        $this->assertSame([$exactly90, $recent, $today], $left);
        $this->assertNotContains((int) $just, $left);
    }

    public function test_a_record_that_only_has_one_old_pointer_keeps_it_so_a_new_device_still_gets_it_from_since_zero(): void
    {
        $upserted = $this->pointer(400, (string) Str::uuid());
        $deleted = $this->pointer(300, (string) Str::uuid(), op: 'delete');

        $this->artisan('sync:prune')->assertSuccessful();

        $this->assertSame([$upserted, $deleted], SyncChange::query()->orderBy('seq')->pluck('seq')->map(fn ($s) => (int) $s)->all());
    }

    public function test_pointers_of_other_records_tenants_and_tables_do_not_supersede_each_other(): void
    {
        $r = (string) Str::uuid();
        $a = Tenant::factory()->create()->id;
        DB::table('sync_changes')->delete(); // creating the tenant wrote its own pointer
        $old = $this->pointer(200, $r, tenant: $a);
        $this->pointer(1, $r, tenant: null);            // same record id, other tenant scope (null = shared): does not supersede
        $this->pointer(1, (string) Str::uuid(), tenant: $a); // other record

        $this->artisan('sync:prune')->assertSuccessful();

        $this->assertTrue(SyncChange::query()->where('seq', $old)->exists());
        $this->assertSame(3, SyncChange::query()->count());
    }

    public function test_old_resolution_pointers_are_deleted_and_recent_ones_stay(): void
    {
        $oldResolution = $this->pointer(91, (string) Str::uuid(), kind: 'resolution');
        $recentResolution = $this->pointer(10, (string) Str::uuid(), kind: 'resolution');

        $this->artisan('sync:prune')->assertSuccessful();

        $this->assertFalse(SyncChange::query()->where('seq', $oldResolution)->exists());
        $this->assertTrue(SyncChange::query()->where('seq', $recentResolution)->exists());
    }

    public function test_the_retention_comes_from_config_or_the_option_and_zero_switches_it_off(): void
    {
        $r = (string) Str::uuid();
        $this->pointer(40, $r);
        $this->pointer(1, $r);

        config(['sync.retention_days' => 30]);
        $this->artisan('sync:prune')->assertSuccessful();
        $this->assertSame(1, SyncChange::query()->count());

        $this->pointer(50, $r);
        $this->pointer(2, $r);
        config(['sync.retention_days' => 0]);
        $this->artisan('sync:prune')->expectsOutputToContain(__('sync.command.prune_off'))->assertSuccessful();
        $this->assertSame(3, SyncChange::query()->count());

        $this->artisan('sync:prune', ['--days' => 45])->assertSuccessful();
        $this->assertFalse(SyncChange::query()->where('recorded_at', CarbonImmutable::parse(self::NOW)->subDays(50)->toDateTimeString())->exists());
    }
}
