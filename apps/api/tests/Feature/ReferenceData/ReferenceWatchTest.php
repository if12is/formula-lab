<?php

namespace Tests\Feature\ReferenceData;

use App\Actions\ReferenceData\AcknowledgeReferenceWatchChangeAction;
use App\Actions\ReferenceData\CheckReferenceWatchSourceAction;
use App\Enums\Confidence;
use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Enums\ReferenceData\ReferenceWatchSource;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Exceptions\Domain\ReferenceWatchException;
use App\Models\CosingEntry;
use App\Models\IfraStandard;
use App\Models\ReferenceWatchAcknowledgement;
use App\Models\ReferenceWatchCheck;
use App\Support\ReferenceWatch\IfraAmendmentsExtractor;
use App\Support\ReferenceWatch\PageTextExtractor;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * X-02 / X-03: the watch over the pages that announce CosIng / IFRA amendments and Egyptian / WTO TBT notices. Every page here is a SYNTHETIC string written in the
 * test (or a file under tests/Fixtures/reference-watch): no real page is read by the suite.
 */
class ReferenceWatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
    }

    private const COSING = 'https://single-market-economy.ec.europa.eu/sectors/cosmetics/cosmetic-ingredient-database_en';

    private const IFRA = 'https://ifrafragrance.org/initiatives-positions/safe-use-fragrance-science/ifra-standards/ifra-standards-documentation';

    /** @param  list<int>  $amendments */
    private function ifraPage(array $amendments, string $noise = ''): string
    {
        $links = implode('', array_map(fn (int $n): string => '<a href="https://example.test/docs/ifra-'.$n.'th-amendment-overview.xlsx">'.$n.'th Amendment</a>', $amendments));

        return "<html><body><nav>{$noise}</nav><main>{$links}</main></body></html>";
    }

    private function check(ReferenceWatchSource $source, ?string $fixtureDir = null): ReferenceWatchCheck
    {
        return app(CheckReferenceWatchSourceAction::class)($source, EtlTrigger::Manual, $fixtureDir);
    }

    public function test_the_ifra_extractor_names_the_amendments_and_ignores_text_around_the_links(): void
    {
        $extractor = new IfraAmendmentsExtractor;

        $a = $extractor->extract($this->ifraPage([49, 50, 51]));
        $b = $extractor->extract($this->ifraPage([49, 50, 51], 'a different menu text'));
        $c = $extractor->extract($this->ifraPage([49, 50, 51, 52]));

        $this->assertSame([49, 50, 51], $a['summary']['amendments']);
        $this->assertSame(51, $a['summary']['latest']);
        $this->assertSame(3, $a['summary']['documents']);
        $this->assertSame($a['hash'], $b['hash'], 'text outside the links is not compared');
        $this->assertNotSame($a['hash'], $c['hash']);
        $this->assertSame(['added_amendments' => [52], 'removed_amendments' => [], 'documents_before' => 3, 'documents_after' => 4], $extractor->diff($a['summary'], $c['summary']));
    }

    public function test_the_ifra_extractor_reads_an_amendment_named_only_in_a_news_link(): void
    {
        $read = (new IfraAmendmentsExtractor)->extract('<main><a href="https://x.test/latest-updates/ifra-news/ifra-52nd-amendment-consultation-closed">news</a></main>');

        $this->assertSame([52], $read['summary']['amendments']);
        $this->assertSame(0, $read['summary']['documents']);
    }

    public function test_the_page_text_extractor_compares_only_what_a_reader_sees(): void
    {
        $extractor = new PageTextExtractor;
        $page = '<html><head><title> My  page </title></head><body><nav>menu</nav><main>Hello   <b>world</b></main><script>var a = 1;</script></body></html>';

        $read = $extractor->extract($page);
        // "Hello world" is 11 characters after the whitespace is collapsed.
        $this->assertSame(11, $read['summary']['text_length']);
        $this->assertSame('My page', $read['summary']['title']);
        $this->assertSame($read['hash'], $extractor->extract(str_replace('var a = 1;', 'var tracker = 99;', $page))['hash']);
        $this->assertSame($read['hash'], $extractor->extract(str_replace('menu', 'another menu', $page))['hash']);
        $this->assertNotSame($read['hash'], $extractor->extract(str_replace('world', 'worlds', $page))['hash']);
        $this->assertSame(['length_before' => 11, 'length_after' => 12], $extractor->diff($read['summary'], $extractor->extract(str_replace('world', 'worlds', $page))['summary']));
    }

    public function test_the_first_look_is_first_seen_then_unchanged_then_changed_with_what_differs(): void
    {
        Http::fakeSequence(self::IFRA)
            ->push($this->ifraPage([50, 51]))
            ->push($this->ifraPage([50, 51]))
            ->push($this->ifraPage([50, 51, 52]));

        $first = $this->check(ReferenceWatchSource::IfraAmendments);
        $this->travel(1)->days();
        $second = $this->check(ReferenceWatchSource::IfraAmendments);
        $this->travel(1)->days();
        $third = $this->check(ReferenceWatchSource::IfraAmendments);

        $this->assertSame(ReferenceWatchOutcome::FirstSeen, $first->outcome);
        $this->assertNull($first->previous_hash);
        $this->assertSame(ReferenceWatchOutcome::Unchanged, $second->outcome);
        $this->assertSame(ReferenceWatchOutcome::Changed, $third->outcome);
        $this->assertSame($second->content_hash, $third->previous_hash);
        $this->assertSame([52], $third->summary['diff']['added_amendments']);
        $this->assertSame(Confidence::L4RegulatoryDb, $third->confidence);
        $this->assertSame(self::IFRA, $third->source_url);
        $this->assertFalse($third->synthetic);
        $this->assertSame(200, $third->http_status);
    }

    public function test_an_unreadable_page_is_recorded_and_the_earlier_look_stays_the_baseline(): void
    {
        Http::fakeSequence(self::COSING)
            ->push('<main>one</main>')
            ->push('blocked', 403)
            ->pushFailedConnection('proxy refused')
            ->push('<main>one</main>');

        $this->check(ReferenceWatchSource::CosingPage);
        $this->travel(1)->days();
        $refused = $this->check(ReferenceWatchSource::CosingPage);
        $this->travel(1)->days();
        $offline = $this->check(ReferenceWatchSource::CosingPage);
        $this->travel(1)->days();
        $back = $this->check(ReferenceWatchSource::CosingPage);

        $this->assertSame(ReferenceWatchOutcome::Unreachable, $refused->outcome);
        $this->assertSame(403, $refused->http_status);
        $this->assertNull($refused->content_hash);
        $this->assertStringContainsString('403', (string) $refused->error);
        $this->assertSame(ReferenceWatchOutcome::Unreachable, $offline->outcome);
        $this->assertStringContainsString('proxy refused', (string) $offline->error);
        $this->assertSame(ReferenceWatchOutcome::Unchanged, $back->outcome, 'compared with the last READABLE look, not with the failures');
    }

    public function test_a_source_with_no_address_is_recorded_as_not_configured_and_nothing_is_fetched(): void
    {
        Http::fake();
        config(['reference_data.watch.sources.wto_tbt_egypt.url' => null]);

        $check = $this->check(ReferenceWatchSource::WtoTbtEgypt);

        $this->assertSame(ReferenceWatchOutcome::NotConfigured, $check->outcome);
        $this->assertNull($check->source_url);
        $this->assertNull($check->content_hash);
        Http::assertNothingSent();
    }

    public function test_a_configured_wto_address_is_looked_at_like_any_other_page(): void
    {
        config(['reference_data.watch.sources.wto_tbt_egypt.url' => 'https://tbt.example.test/egypt']);
        Http::fake(['tbt.example.test/*' => Http::response('<main>Notification 1</main>')]);

        $check = $this->check(ReferenceWatchSource::WtoTbtEgypt);

        $this->assertSame(ReferenceWatchOutcome::FirstSeen, $check->outcome);
        $this->assertSame('https://tbt.example.test/egypt', $check->source_url);
    }

    public function test_a_fixture_look_is_synthetic_and_never_compared_with_a_real_one(): void
    {
        Http::fake([self::COSING => Http::response('<main>Real page</main>')]);
        $dir = base_path('tests/Fixtures/reference-watch');

        $real = $this->check(ReferenceWatchSource::CosingPage);
        $this->travel(1)->days();
        $fixture = $this->check(ReferenceWatchSource::CosingPage, $dir);
        $this->travel(1)->days();
        $again = $this->check(ReferenceWatchSource::CosingPage, $dir);

        $this->assertFalse($real->synthetic);
        $this->assertTrue($fixture->synthetic);
        $this->assertNull($fixture->source_url);
        $this->assertSame(ReferenceWatchOutcome::FirstSeen, $fixture->outcome, 'a fixture is not compared with the real page');
        $this->assertSame(ReferenceWatchOutcome::Unchanged, $again->outcome);
    }

    public function test_a_fixture_run_for_a_source_without_a_file_raises_and_records_nothing(): void
    {
        try {
            $this->check(ReferenceWatchSource::EgyptStandards, base_path('tests/Fixtures/reference-watch'));
            $this->fail('expected an exception');
        } catch (ReferenceWatchException $exception) {
            $this->assertStringContainsString('egypt_standards.html', $exception->getMessage());
        }
        $this->assertSame(0, ReferenceWatchCheck::query()->count());
    }

    public function test_a_look_never_touches_a_reference_table(): void
    {
        Http::fake([self::IFRA => Http::response($this->ifraPage([51, 52]))]);
        $cosing = CosingEntry::query()->count();
        $ifra = IfraStandard::query()->count();

        $this->check(ReferenceWatchSource::IfraAmendments);

        $this->assertSame([$cosing, $ifra], [CosingEntry::query()->count(), IfraStandard::query()->count()]);
    }

    public function test_the_log_is_append_only(): void
    {
        $check = ReferenceWatchCheck::factory()->create();
        $ack = ReferenceWatchAcknowledgement::factory()->create(['reference_watch_check_id' => ReferenceWatchCheck::factory()->create(['outcome' => ReferenceWatchOutcome::Changed])->id]);

        foreach ([[$check, ['error' => 'edited']], [$ack, ['note' => 'edited']]] as [$row, $change]) {
            try {
                $row->update($change);
                $this->fail('expected the row to be immutable');
            } catch (ImmutableRecordException) {
                $this->addToAssertionCount(1);
            }
            try {
                $row->delete();
                $this->fail('expected the row to be immutable');
            } catch (ImmutableRecordException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_only_a_change_can_be_acknowledged_and_only_once(): void
    {
        $acknowledge = app(AcknowledgeReferenceWatchChangeAction::class);
        $changed = ReferenceWatchCheck::factory()->create(['outcome' => ReferenceWatchOutcome::Changed]);
        $unchanged = ReferenceWatchCheck::factory()->create(['outcome' => ReferenceWatchOutcome::Unchanged]);

        $ack = $acknowledge($changed, auth()->id(), '  Read it.  ');
        $this->assertSame('Read it.', $ack->note);
        $this->assertSame(auth()->id(), $ack->user_id);

        $this->assertThrows(fn () => $acknowledge($changed, null, null), ReferenceWatchException::class);
        $this->assertThrows(fn () => $acknowledge($unchanged, null, null), ReferenceWatchException::class);
        $this->assertSame(1, ReferenceWatchAcknowledgement::query()->count());
    }

    public function test_the_command_records_looks_flags_synthetic_ones_and_exits_non_zero_when_a_page_cannot_be_read(): void
    {
        Http::fake([self::COSING => Http::response('<main>x</main>'), self::IFRA => fn () => throw new ConnectionException('refused')]);
        config(['reference_data.watch.sources.wto_tbt_egypt.url' => null, 'reference_data.watch.sources.egypt_standards.url' => null]);

        $this->artisan('reference:watch')
            ->expectsOutputToContain('First look')
            ->expectsOutputToContain('Page could not be read')
            ->expectsOutputToContain('No address configured')
            ->assertExitCode(1);

        $this->assertSame(4, ReferenceWatchCheck::query()->count());
        $this->assertSame(0, ReferenceWatchCheck::query()->where('trigger', EtlTrigger::Schedule->value)->count());
    }

    public function test_the_command_with_a_fixture_dir_only_looks_at_sources_that_have_a_file(): void
    {
        $this->artisan('reference:watch', ['--fixture-dir' => base_path('tests/Fixtures/reference-watch'), '--scheduled' => true])
            ->expectsOutputToContain('[synthetic: from a test file]')
            ->expectsOutputToContain('skipped')
            ->assertExitCode(0);

        $this->assertSame([ReferenceWatchSource::CosingPage, ReferenceWatchSource::IfraAmendments], ReferenceWatchCheck::query()->orderBy('source_key')->get()->pluck('source_key')->all());
        $this->assertSame(2, ReferenceWatchCheck::query()->where('synthetic', true)->where('trigger', EtlTrigger::Schedule->value)->count());
    }

    public function test_the_command_rejects_an_unknown_source(): void
    {
        $this->artisan('reference:watch', ['--source' => ['nope']])->assertExitCode(1);
        $this->assertSame(0, ReferenceWatchCheck::query()->count());
    }

    public function test_the_watch_is_scheduled_weekly_on_the_configured_day(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'reference:watch'));

        $this->assertNotNull($event);
        $this->assertStringContainsString('--scheduled', (string) $event->command);
        $this->assertSame('20 5 * * 1', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_the_watch_tab_lists_looks_filters_by_review_state_and_flags_open_changes(): void
    {
        $open = ReferenceWatchCheck::factory()->create(['source_key' => ReferenceWatchSource::IfraAmendments, 'outcome' => ReferenceWatchOutcome::Changed, 'checked_at' => now()->subDay(), 'summary' => ['kind' => 'ifra_amendments', 'amendments' => [51, 52], 'latest' => 52, 'documents' => 5, 'diff' => ['added_amendments' => [52]]]]);
        $read = ReferenceWatchCheck::factory()->create(['source_key' => ReferenceWatchSource::CosingPage, 'outcome' => ReferenceWatchOutcome::Changed, 'checked_at' => now()->subDays(2)]);
        ReferenceWatchAcknowledgement::factory()->create(['reference_watch_check_id' => $read->id, 'user_id' => auth()->id(), 'note' => 'ok']);
        ReferenceWatchCheck::factory()->create(['outcome' => ReferenceWatchOutcome::Unchanged, 'checked_at' => now()->subDays(3)]);

        $this->get(route('reference-data.show', ['view' => 'watch']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ReferenceData/Index')
            ->where('view', 'watch')
            ->where('watch.open_changes', 1)
            ->where('list.meta.total', 3)
            ->has('watch.sources', 4)
            ->where('tabs', fn ($tabs) => collect($tabs)->firstWhere('value', 'watch')['count'] === 3));

        $this->get(route('reference-data.show', ['view' => 'watch', 'state' => 'open']))->assertInertia(fn (Assert $page) => $page
            ->where('list.meta.total', 1)
            ->where('list.rows.0.id', $open->id)
            ->where('list.rows.0.open', true)
            ->where('list.rows.0.acknowledge_url', route('reference-data.watch.acknowledge', $open, false)));

        $this->get(route('reference-data.show', ['view' => 'watch', 'state' => 'reviewed']))->assertInertia(fn (Assert $page) => $page
            ->where('list.meta.total', 1)
            ->where('list.rows.0.id', $read->id)
            ->where('list.rows.0.acknowledgement.note', 'ok'));

        $this->get(route('reference-data.show', ['view' => 'watch', 'source' => 'ifra_amendments', 'outcome' => 'changed']))->assertInertia(fn (Assert $page) => $page->where('list.meta.total', 1));
        $this->get(route('reference-data.show', ['view' => 'watch', 'sort' => 'source', 'dir' => 'asc']))->assertInertia(fn (Assert $page) => $page->where('list.rows.0.source', 'cosing_page'));
    }

    public function test_acknowledging_through_the_screen_records_the_person_and_changes_no_data(): void
    {
        $check = ReferenceWatchCheck::factory()->create(['outcome' => ReferenceWatchOutcome::Changed]);

        $this->post(route('reference-data.watch.acknowledge', $check), ['note' => 'Read the 52nd amendment notice.'])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('reference_watch_acknowledgements', ['reference_watch_check_id' => $check->id, 'user_id' => auth()->id(), 'note' => 'Read the 52nd amendment notice.']);

        $this->post(route('reference-data.watch.acknowledge', $check))->assertRedirect()->assertSessionHas('error');
        $this->assertSame(1, ReferenceWatchAcknowledgement::query()->count());
        $this->post(route('reference-data.watch.acknowledge', $check), ['note' => str_repeat('x', 1001)])->assertSessionHasErrors('note');
    }

    public function test_acknowledging_a_look_that_is_not_a_change_is_refused(): void
    {
        $check = ReferenceWatchCheck::factory()->create(['outcome' => ReferenceWatchOutcome::Unchanged]);

        $this->post(route('reference-data.watch.acknowledge', $check))->assertSessionHas('error');
        $this->assertSame(0, ReferenceWatchAcknowledgement::query()->count());
    }
}
