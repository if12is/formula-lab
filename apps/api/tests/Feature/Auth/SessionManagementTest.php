<?php

namespace Tests\Feature\Auth;

use App\Actions\Account\ListUserSessionsAction;
use App\Actions\Account\RevokeOtherSessionsAction;
use App\Actions\Account\RevokeUserSessionAction;
use App\Enums\Role;
use App\Enums\UserEventType;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use App\Models\UserAccessEvent;
use App\Support\Auth\DeviceLabel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** U-08: the signed-in person sees their own browser sessions, ends one or all the others, never the current one and never another account's. */
class SessionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    private const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    private function openSession(User $user, string $agent = self::CHROME_WINDOWS, int $lastActivity = 1_700_000_000): string
    {
        $id = Str::random(40);
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.7', 'user_agent' => $agent, 'payload' => '', 'last_activity' => $lastActivity]);

        return $id;
    }

    public function test_it_lists_only_my_sessions_newest_first_with_the_current_one_marked(): void
    {
        $me = User::factory()->withRole(Role::Chemist)->create();
        $other = User::factory()->withRole(Role::Chemist)->create();
        $older = $this->openSession($me, self::CHROME_WINDOWS, 1_700_000_000);
        $newer = $this->openSession($me, 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1', 1_700_000_500);
        $theirs = $this->openSession($other);

        $rows = app(ListUserSessionsAction::class)($me, $older);

        $this->assertSame([$newer, $older], array_column($rows, 'id'));
        $this->assertNotContains($theirs, array_column($rows, 'id'));
        $this->assertSame([false, true], array_column($rows, 'current'));
        $this->assertSame(['Safari', 'iOS'], [$rows[0]['browser'], $rows[0]['system']]);
        $this->assertSame(['Chrome', 'Windows', '10.0.0.7'], [$rows[1]['browser'], $rows[1]['system'], $rows[1]['ip']]);
    }

    public function test_the_screen_is_sent_my_sessions_and_nobody_elses(): void
    {
        $me = User::factory()->withRole(Role::Chemist)->create();
        $mine = $this->openSession($me);
        $theirs = $this->openSession(User::factory()->withRole(Role::Chemist)->create());
        $this->actingAs($me);

        $this->get(route('account.security'))->assertInertia(fn (Assert $page) => $page
            ->has('sessions', 1)
            ->where('sessions.0.id', $mine)
            ->where('sessions.0.current', false)
            ->where('sessions', fn ($sessions) => ! collect($sessions)->pluck('id')->contains($theirs)));
    }

    public function test_it_ends_one_other_session_and_records_it(): void
    {
        $me = User::factory()->owner()->create();
        $target = $this->openSession($me);
        $keep = $this->openSession($me);
        $this->actingAs($me);

        $this->delete(route('account.sessions.revoke', $target))->assertSessionHas('success', __('account.sessions.revoked'));

        $this->assertDatabaseMissing('sessions', ['id' => $target]);
        $this->assertDatabaseHas('sessions', ['id' => $keep]);
        $this->assertSame([UserEventType::SessionRevoked], UserAccessEvent::query()->where('user_id', $me->id)->pluck('event')->all());
    }

    public function test_it_will_not_end_another_accounts_session_or_one_that_does_not_exist(): void
    {
        $me = User::factory()->owner()->create();
        $theirs = $this->openSession(User::factory()->owner()->create());
        $this->actingAs($me);

        $this->delete(route('account.sessions.revoke', $theirs))->assertSessionHas('error', __('exceptions.access_session_not_found'));
        $this->delete(route('account.sessions.revoke', Str::random(40)))->assertSessionHas('error', __('exceptions.access_session_not_found'));

        $this->assertDatabaseHas('sessions', ['id' => $theirs]);
        $this->assertSame(0, UserAccessEvent::query()->count());
    }

    public function test_the_current_session_cannot_be_ended_from_the_list(): void
    {
        $me = User::factory()->owner()->create();
        $current = $this->openSession($me);

        $this->assertThrows(fn () => app(RevokeUserSessionAction::class)($me, $current, $current), AccessException::class);

        $this->assertDatabaseHas('sessions', ['id' => $current]);
        $this->assertSame(0, UserAccessEvent::query()->count());
    }

    public function test_ending_the_others_keeps_the_current_and_other_accounts_untouched(): void
    {
        $me = User::factory()->owner()->create();
        $other = User::factory()->owner()->create();
        $current = $this->openSession($me);
        $one = $this->openSession($me);
        $two = $this->openSession($me);
        $theirs = $this->openSession($other);

        $count = app(RevokeOtherSessionsAction::class)($me, $current);

        $this->assertSame(2, $count);
        $this->assertDatabaseMissing('sessions', ['id' => $one]);
        $this->assertDatabaseMissing('sessions', ['id' => $two]);
        $this->assertDatabaseHas('sessions', ['id' => $current]);
        $this->assertDatabaseHas('sessions', ['id' => $theirs]);
        $event = UserAccessEvent::query()->where('user_id', $me->id)->firstOrFail();
        $this->assertSame([UserEventType::OtherSessionsRevoked, ['count' => 2]], [$event->event, $event->after]);
    }

    public function test_the_route_ends_all_my_sessions_but_not_other_accounts(): void
    {
        $me = User::factory()->owner()->create();
        $mine = $this->openSession($me);
        $theirs = $this->openSession(User::factory()->owner()->create());
        $this->actingAs($me);

        $this->delete(route('account.sessions.revoke-others'))->assertSessionHas('success', trans_choice('account.sessions.others_revoked', 1, ['count' => 1]));

        $this->assertDatabaseMissing('sessions', ['id' => $mine]);
        $this->assertDatabaseHas('sessions', ['id' => $theirs]);
    }

    public function test_ending_the_others_when_there_are_none_says_so_and_records_nothing(): void
    {
        $me = User::factory()->owner()->create();
        $this->actingAs($me);

        $this->delete(route('account.sessions.revoke-others'))->assertSessionHas('success', trans_choice('account.sessions.others_revoked', 0, ['count' => 0]));

        $this->assertSame(0, UserAccessEvent::query()->count());
    }

    public function test_a_signed_out_visitor_cannot_end_a_session(): void
    {
        $me = User::factory()->owner()->create();
        $target = $this->openSession($me);

        $this->delete(route('account.sessions.revoke', $target))->assertRedirect(route('login'));
        $this->delete(route('account.sessions.revoke-others'))->assertRedirect(route('login'));

        $this->assertDatabaseHas('sessions', ['id' => $target]);
    }

    public function test_the_device_label_reads_common_agents_and_admits_when_it_cannot(): void
    {
        $this->assertSame(['browser' => 'Chrome', 'system' => 'Windows'], DeviceLabel::parse(self::CHROME_WINDOWS));
        $this->assertSame(['browser' => 'Edge', 'system' => 'Windows'], DeviceLabel::parse(self::CHROME_WINDOWS.' Edg/120.0'));
        $this->assertSame(['browser' => 'Firefox', 'system' => 'Linux'], DeviceLabel::parse('Mozilla/5.0 (X11; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0'));
        $this->assertSame(['browser' => null, 'system' => null], DeviceLabel::parse(null));
        $this->assertSame(['browser' => null, 'system' => null], DeviceLabel::parse('curl/8'));
    }
}
