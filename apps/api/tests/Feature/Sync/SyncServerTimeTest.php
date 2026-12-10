<?php

namespace Tests\Feature\Sync;

use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSyncFixtures;
use Tests\TestCase;

/** U-09 follow-up: both sync responses carry the server's UTC time from the Laravel Clock, in the exact shape the desktop licence check parses. */
class SyncServerTimeTest extends TestCase
{
    use BuildsSyncFixtures, RefreshDatabase;

    /** The desktop sync endpoint authenticates by the signed licence, with no signed-in account: the test makes its requests the same way. */
    protected bool $signedInAsOwner = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSync();
    }

    /** @return list<array<string, mixed>> */
    private function onePrice(): array
    {
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $row = $this->priceRow($this->uuid(), $m->id, $s->id);

        return [$this->syncEntry('prices', $row['id'], 'upsert', $row)];
    }

    public function test_pull_and_push_answer_with_the_clock_time_in_utc_whatever_the_app_timezone(): void
    {
        // 14:30:45.678 in Cairo (+02:00 in December) is 12:30:45 UTC: the field is UTC, whole seconds, with the Z suffix.
        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse('2026-12-10 14:30:45.678', 'Africa/Cairo')));

        $this->pull(0)->assertOk()->assertJsonPath('server_time', '2026-12-10T12:30:45Z');
        $this->push($this->onePrice())->assertOk()->assertJsonPath('server_time', '2026-12-10T12:30:45Z');
    }

    public function test_the_time_follows_the_clock_so_it_is_never_cached_or_computed_elsewhere(): void
    {
        $clock = new FixedClock(CarbonImmutable::parse('2026-12-10T00:00:00Z'));
        $this->app->instance(Clock::class, $clock);
        $first = $this->pull(0)->json('server_time');
        $clock->advanceTo(CarbonImmutable::parse('2026-12-10T00:00:07Z'));

        $this->assertSame('2026-12-10T00:00:00Z', $first);
        $this->assertSame('2026-12-10T00:00:07Z', $this->pull(0)->json('server_time'));
    }

    public function test_a_refused_request_gets_no_time(): void
    {
        $this->getJson('/api/sync/pull?since=0')->assertStatus(401)->assertJsonMissingPath('server_time');
    }
}
