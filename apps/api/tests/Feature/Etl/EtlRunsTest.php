<?php

namespace Tests\Feature\Etl;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Etl\EtlTrigger;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Models\EtlRun;
use App\Models\ReferenceImport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\fakes\sanad\SanadFake;
use Tests\Feature\Sanad\SanadTestCase;

/** V-03: etl_runs (append-only history), the lock, scheduled vs manual, the failure record, and the schedule itself. No call leaves the test: every HTTP request is faked. */
class EtlRunsTest extends SanadTestCase
{
    use BuildsReferenceFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        app()->setLocale('en');
        $this->fakeStorage();
        $this->freezeClock();
    }

    private function fakeCosingDownloads(): void
    {
        Http::fake(['api.tech.ec.europa.eu/*' => Http::response($this->fixtureText('cosing-annex-iii-synthetic-v1.csv'), 200)]);
    }

    public function test_a_manual_cosing_run_is_recorded_with_what_it_read(): void
    {
        $this->fakeCosingDownloads();

        $this->artisan('etl:cosing', ['--annex' => ['III']])->assertSuccessful();

        $run = EtlRun::query()->sole();
        $this->assertSame([EtlJob::Cosing, EtlTrigger::Manual, EtlRunStatus::Succeeded], [$run->job, $run->trigger, $run->status]);
        $this->assertNull($run->failure_reason);
        $this->assertSame('cosing_annex_iii', $run->summary['datasets'][0]['dataset']);
        $this->assertSame([5, 5], [$run->summary['datasets'][0]['rows_read'], $run->summary['datasets'][0]['rows_new']]);
        $this->assertSame(ReferenceImport::query()->sole()->getKey(), $run->summary['datasets'][0]['import_id']);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.tech.ec.europa.eu/cosing20/1.0/api/annexes/III/export-csv'));
    }

    public function test_the_scheduled_flag_marks_the_run_and_an_unchanged_file_is_still_a_recorded_success(): void
    {
        $this->fakeCosingDownloads();

        $this->artisan('etl:cosing', ['--annex' => ['III']])->assertSuccessful();
        $this->artisan('etl:cosing', ['--annex' => ['III'], '--scheduled' => true])->assertSuccessful();

        $runs = EtlRun::query()->orderBy('started_at')->orderBy('id')->get();
        $this->assertCount(2, $runs);
        $scheduled = $runs->firstWhere('trigger', EtlTrigger::Schedule);
        $this->assertSame(EtlRunStatus::Succeeded, $scheduled->status);
        $this->assertTrue($scheduled->summary['datasets'][0]['unchanged_file']);
        $this->assertSame(1, ReferenceImport::query()->count());
    }

    public function test_a_failed_download_is_recorded_as_failed_with_the_reason_and_the_command_fails(): void
    {
        Http::fake(['api.tech.ec.europa.eu/*' => Http::response('', 500)]);

        $this->artisan('etl:cosing', ['--annex' => ['III']])->assertFailed();

        $run = EtlRun::query()->sole();
        $this->assertSame(EtlRunStatus::Failed, $run->status);
        $this->assertStringContainsString('HTTP 500', (string) $run->failure_reason);
        $this->assertSame(0, ReferenceImport::query()->count());
    }

    public function test_a_run_that_finds_the_lock_taken_does_nothing_and_is_recorded_as_skipped(): void
    {
        Http::fake();
        $lock = Cache::lock('etl-run:etl:cosing', 60);
        $this->assertTrue($lock->get());

        $this->artisan('etl:cosing', ['--annex' => ['III']])->expectsOutputToContain('already running')->assertSuccessful();
        $lock->release();

        $run = EtlRun::query()->sole();
        $this->assertSame(EtlRunStatus::Skipped, $run->status);
        $this->assertSame('locked', $run->summary['skipped']);
        Http::assertNothingSent();
        $this->assertSame(0, ReferenceImport::query()->count());
    }

    public function test_the_lock_is_released_after_a_run_so_the_next_one_starts(): void
    {
        $this->fakeCosingDownloads();

        $this->artisan('etl:cosing', ['--annex' => ['III']])->assertSuccessful();
        $this->artisan('etl:cosing', ['--annex' => ['III']])->assertSuccessful();

        $this->assertSame([EtlRunStatus::Succeeded, EtlRunStatus::Succeeded], EtlRun::query()->orderBy('id')->get()->map->status->all());
    }

    public function test_the_hand_extracted_commands_leave_a_run_too(): void
    {
        Http::fake();

        $this->artisan('etl:codex', ['--file' => $this->fixturePath('codex-oils-synthetic-v1.csv')])->assertSuccessful();
        $this->artisan('etl:did')->assertFailed();

        $this->assertSame(
            [[EtlJob::Codex, EtlRunStatus::Succeeded], [EtlJob::Did, EtlRunStatus::Failed]],
            EtlRun::query()->orderBy('started_at')->orderBy('job')->get()->map(fn (EtlRun $run): array => [$run->job, $run->status])->all(),
        );
        Http::assertNothingSent();
    }

    public function test_the_price_sync_reads_sanad_for_every_tenant_and_records_the_totals(): void
    {
        SanadFake::use();
        SanadFake::suppliers(SanadFake::fixture('suppliers'));
        SanadFake::purchases(SanadFake::fixture('purchases'));

        $this->artisan('etl:prices', ['--scheduled' => true])->assertSuccessful();

        $run = EtlRun::query()->sole();
        $this->assertSame([EtlJob::Prices, EtlTrigger::Schedule, EtlRunStatus::Succeeded], [$run->job, $run->trigger, $run->status]);
        $this->assertSame(1, $run->summary['prices']['tenants']);
        $this->assertGreaterThan(0, $run->summary['prices']['accepted']);
    }

    public function test_the_price_sync_is_recorded_as_skipped_not_as_success_until_sanad_is_configured(): void
    {
        config(['sanad.client.base_url' => null]);
        Http::fake();

        $this->artisan('etl:prices')->assertSuccessful();

        $run = EtlRun::query()->sole();
        $this->assertSame(EtlRunStatus::Skipped, $run->status);
        $this->assertSame('not_configured', $run->summary['skipped']);
        Http::assertNothingSent();
    }

    public function test_the_price_sync_records_a_failure_when_sanad_does_not_answer(): void
    {
        SanadFake::use();
        Http::fake(['*' => Http::response('', 503)]);

        $this->artisan('etl:prices')->assertFailed();

        $run = EtlRun::query()->sole();
        $this->assertSame(EtlRunStatus::Failed, $run->status);
        $this->assertNotNull($run->failure_reason);
    }

    public function test_etl_runs_is_append_only_in_the_model_and_in_the_database(): void
    {
        $run = EtlRun::factory()->create();

        try {
            $run->update(['status' => EtlRunStatus::Failed]);
            $this->fail('the model must refuse an update');
        } catch (ImmutableRecordException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(QueryException::class);
        DB::table('etl_runs')->where('id', $run->getKey())->delete();
    }

    public function test_cosing_runs_weekly_and_prices_daily_with_no_overlap(): void
    {
        $events = collect(app(Schedule::class)->events());
        $cosing = $events->first(fn ($event) => str_contains($event->command, 'etl:cosing'));
        $prices = $events->first(fn ($event) => str_contains($event->command, 'etl:prices'));

        $this->assertNotNull($cosing);
        $this->assertNotNull($prices);
        $this->assertSame('30 3 * * 0', $cosing->expression);
        $this->assertSame('10 4 * * *', $prices->expression);
        $this->assertTrue($cosing->withoutOverlapping);
        $this->assertTrue($prices->withoutOverlapping);
        $this->assertStringContainsString('--scheduled', $cosing->command);
        $this->assertStringContainsString('--scheduled', $prices->command);

        $manual = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command, 'etl:codex') || str_contains($event->command, 'etl:did') || str_contains($event->command, 'etl:ifra'));
        $this->assertCount(0, $manual, 'only CosIng and the price sync are scheduled');
    }
}
