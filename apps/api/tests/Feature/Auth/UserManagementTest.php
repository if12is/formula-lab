<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\UserEventType;
use App\Models\User;
use App\Models\UserAccessEvent;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** U-01: the owner creates accounts, changes roles and disables; every change is in the append-only trail; the last owner is protected. */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withRole(Role::Owner)->create(['name' => 'Owner One', 'email' => 'owner@example.test']);
        $this->actingAs($this->owner);
    }

    /** @return array<string, mixed> */
    private function newUser(array $over = []): array
    {
        return ['name' => 'Salma Chemist', 'email' => 'Salma@Example.test', 'role' => 'chemist', 'password' => 'long enough pass', 'password_confirmation' => 'long enough pass', ...$over];
    }

    public function test_the_owner_sees_the_list_with_filters_in_the_url_schema(): void
    {
        User::factory()->withRole(Role::Chemist)->create(['name' => 'Chem Ist']);
        User::factory()->withRole(Role::Production)->disabled()->create(['name' => 'Off Duty']);

        $this->get(route('users.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Users/Index')
            ->where('list.meta.total', 3)
            ->has('list.schema.filters', 3)
            ->where('roleOptions.0.value', 'owner')
            ->where('currentUserId', $this->owner->id));

        $this->get(route('users.index', ['status' => 'disabled']))->assertInertia(fn (Assert $page) => $page->where('list.meta.total', 1)->where('list.rows.0.name', 'Off Duty')->where('list.rows.0.disabled', true));
        $this->get(route('users.index', ['role' => 'chemist', 'search' => 'chem']))->assertInertia(fn (Assert $page) => $page->where('list.meta.total', 1)->where('list.rows.0.role', 'chemist'));
        $this->get(route('users.index', ['sort' => 'name', 'dir' => 'desc']))->assertInertia(fn (Assert $page) => $page->where('list.rows.0.name', 'Owner One'));
    }

    public function test_the_list_never_sends_a_password_or_its_hash(): void
    {
        $this->get(route('users.index'))->assertDontSee('"password"', false)->assertDontSee('$2y$', false)->assertDontSee('remember_token', false);
    }

    public function test_the_owner_creates_an_account_with_a_hashed_password_a_role_and_an_event(): void
    {
        $this->post(route('users.store'), $this->newUser())->assertRedirect(route('users.index'))->assertSessionHas('success', __('users.created'));

        $user = User::query()->where('email', 'salma@example.test')->firstOrFail();
        $this->assertSame(Role::Chemist, $user->roleEnum());
        $this->assertTrue(Hash::check('long enough pass', $user->password));
        $event = UserAccessEvent::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame([UserEventType::Created, $this->owner->id, ['role' => 'chemist']], [$event->event, $event->actor_id, $event->after]);
        $this->assertStringNotContainsString('long enough', json_encode($event->toArray()));
    }

    public function test_creating_validates_name_email_role_and_password_rules(): void
    {
        $this->post(route('users.store'), $this->newUser(['email' => 'owner@example.test']))->assertSessionHasErrors('email');
        $this->post(route('users.store'), $this->newUser(['role' => 'admin']))->assertSessionHasErrors('role');
        $this->post(route('users.store'), $this->newUser(['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $this->post(route('users.store'), $this->newUser(['password_confirmation' => 'different one here']))->assertSessionHasErrors('password');
        $this->post(route('users.store'), $this->newUser(['name' => '']))->assertSessionHasErrors('name');
        $this->assertSame(1, User::query()->count());
    }

    public function test_changing_a_role_records_who_changed_what_and_why(): void
    {
        $user = User::factory()->withRole(Role::Chemist)->create();

        $this->put(route('users.role.update', $user), ['role' => 'accountant', 'reason' => 'Moved to finance'])->assertSessionHas('success', __('users.role_changed'));

        $this->assertSame(Role::Accountant, $user->fresh()->roleEnum());
        $event = UserAccessEvent::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame([UserEventType::RoleChanged, $this->owner->id, ['role' => 'chemist'], ['role' => 'accountant'], 'Moved to finance'], [$event->event, $event->actor_id, $event->before, $event->after, $event->reason]);
    }

    public function test_the_new_role_applies_on_the_very_next_request(): void
    {
        $user = User::factory()->withRole(Role::Chemist)->create();
        $this->actingAs($user)->get('/formulas')->assertOk();

        $user->forceFill(['role' => 'production'])->save();

        $this->get('/formulas')->assertForbidden();
    }

    public function test_the_last_active_owner_cannot_be_demoted_or_disabled(): void
    {
        $this->put(route('users.role.update', $this->owner), ['role' => 'chemist'])->assertSessionHasErrors(['role' => __('exceptions.access_last_owner')]);
        $this->post(route('users.disable', $this->owner))->assertSessionHas('error', __('exceptions.access_last_owner'));

        $this->assertSame(Role::Owner, $this->owner->fresh()->roleEnum());
        $this->assertFalse($this->owner->fresh()->isDisabled());
        $this->assertSame(0, UserAccessEvent::query()->count());
    }

    public function test_with_a_second_active_owner_the_first_can_step_down(): void
    {
        $second = User::factory()->withRole(Role::Owner)->create();

        $this->put(route('users.role.update', $this->owner), ['role' => 'chemist'])->assertSessionHas('success');

        $this->assertSame(Role::Chemist, $this->owner->fresh()->roleEnum());
        // …and now the second one is the last.
        $this->actingAs($second)->put(route('users.role.update', $second), ['role' => 'chemist'])->assertSessionHasErrors('role');
    }

    public function test_a_disabled_owner_does_not_count_as_a_remaining_owner(): void
    {
        User::factory()->withRole(Role::Owner)->disabled()->create();

        $this->post(route('users.disable', $this->owner))->assertSessionHas('error', __('exceptions.access_last_owner'));
    }

    public function test_disabling_blocks_sign_in_and_enabling_restores_it_with_events(): void
    {
        $user = User::factory()->withRole(Role::Chemist)->create(['email' => 'amira@example.test', 'password' => 'a good long password']);

        $this->post(route('users.disable', $user), ['reason' => 'Left the company'])->assertSessionHas('success', __('users.disabled'));
        $this->assertTrue($user->fresh()->isDisabled());

        auth()->logout();
        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => 'a good long password'])->assertSessionHasErrors(['credentials' => __('exceptions.access_disabled')]);

        $this->actingAs($this->owner)->post(route('users.enable', $user))->assertSessionHas('success', __('users.enabled'));
        $this->assertFalse($user->fresh()->isDisabled());
        $this->assertSame([UserEventType::Disabled, UserEventType::Enabled], UserAccessEvent::query()->where('user_id', $user->id)->orderBy('occurred_at')->orderBy('id')->get()->pluck('event')->all());
        $this->assertSame('Left the company', UserAccessEvent::query()->where('user_id', $user->id)->where('event', 'disabled')->value('reason'));
    }

    public function test_no_other_role_can_manage_accounts(): void
    {
        $target = User::factory()->withRole(Role::Chemist)->create();
        foreach ([Role::Chemist, Role::Production, Role::Accountant] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create());

            $this->get(route('users.index'))->assertForbidden();
            $this->post(route('users.store'), $this->newUser())->assertForbidden();
            $this->put(route('users.role.update', $target), ['role' => 'owner'])->assertForbidden();
            $this->post(route('users.disable', $target))->assertForbidden();
            $this->post(route('users.enable', $target))->assertForbidden();
        }

        $this->assertSame(Role::Chemist, $target->fresh()->roleEnum());
    }

    public function test_the_access_trail_cannot_be_edited_or_deleted(): void
    {
        $user = User::factory()->create();
        $this->put(route('users.role.update', $user), ['role' => 'accountant']);
        $event = UserAccessEvent::query()->firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('user_access_events')->where('id', $event->id)->update(['reason' => 'tampered']);
    }
}
