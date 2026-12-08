<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\UserEventType;
use App\Models\User;
use App\Models\UserAccessEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** U-01: e-mail + password sign-in on the Laravel session: fixation, throttle, lockout wording, no user enumeration, hashing, sign-out. */
class SignInTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    private const PASSWORD = 'correct horse battery';

    private function account(array $state = [], Role $role = Role::Chemist): User
    {
        return User::factory()->withRole($role)->create(['email' => 'amira@example.test', 'password' => self::PASSWORD, ...$state]);
    }

    public function test_the_sign_in_screen_is_open_to_a_visitor(): void
    {
        $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('urls.login', route('login.attempt', [], false)));
    }

    public function test_a_visitor_is_sent_to_sign_in_from_any_screen_and_comes_back_after(): void
    {
        $this->get('/formulas')->assertRedirect(route('login'));
        $this->account();

        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD])->assertRedirect('/formulas');
        $this->assertAuthenticated();
    }

    public function test_a_json_request_without_an_account_gets_401_not_a_redirect(): void
    {
        $this->getJson('/formulas')->assertUnauthorized();
        $this->postJson('/api/assistant/ask', ['question' => 'hi'])->assertUnauthorized();
    }

    public function test_the_right_password_signs_in_records_it_and_goes_home(): void
    {
        $user = $this->account();

        $this->post(route('login.attempt'), ['email' => ' Amira@Example.test ', 'password' => self::PASSWORD])->assertRedirect(route('home', [], false));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $event = UserAccessEvent::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame([UserEventType::SignedIn, $user->id], [$event->event, $event->actor_id]);
    }

    public function test_the_session_id_changes_on_sign_in_so_a_planted_session_is_useless(): void
    {
        $this->account();
        $this->get(route('login'));
        $before = session()->getId();

        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD]);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_an_unknown_address_and_a_wrong_password_give_the_same_answer(): void
    {
        $this->account();

        $wrong = $this->from(route('login'))->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => 'not the password']);
        $unknown = $this->from(route('login'))->post(route('login.attempt'), ['email' => 'nobody@example.test', 'password' => 'not the password']);

        $wrong->assertRedirect(route('login'))->assertSessionHasErrors(['credentials' => __('exceptions.access_invalid_credentials')]);
        $unknown->assertRedirect(route('login'))->assertSessionHasErrors(['credentials' => __('exceptions.access_invalid_credentials')]);
        $this->assertSame(session('errors')->getBag('default')->all(), $wrong->baseResponse->getSession()->get('errors')->getBag('default')->all());
        $this->assertGuest();
    }

    public function test_the_failure_message_never_names_which_part_was_wrong_in_either_language(): void
    {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertNotSame('exceptions.access_invalid_credentials', __('exceptions.access_invalid_credentials'));
        }
        app()->setLocale('en');
        $this->assertStringNotContainsString('exist', __('exceptions.access_invalid_credentials'));
        $this->assertStringNotContainsString('found', __('exceptions.access_invalid_credentials'));
    }

    public function test_a_disabled_account_cannot_sign_in_and_only_a_right_password_learns_why(): void
    {
        $this->account(['disabled_at' => now()]);

        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => 'wrong'])->assertSessionHasErrors(['credentials' => __('exceptions.access_invalid_credentials')]);
        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD])->assertSessionHasErrors(['credentials' => __('exceptions.access_disabled')]);
        $this->assertGuest();
    }

    public function test_five_wrong_tries_lock_the_address_with_a_translated_message_even_for_the_right_password(): void
    {
        $this->account();
        for ($try = 0; $try < (int) config('rbac.login.max_attempts'); $try++) {
            $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => 'wrong '.$try]);
        }

        $response = $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD]);

        $message = session('errors')->first('credentials');
        $this->assertMatchesRegularExpression('/\d+/', $message);
        $this->assertSame(__('exceptions.access_throttled', ['seconds' => (int) preg_replace('/\D/', '', $message)]), $message);
        $this->assertStringNotContainsString('exceptions.', $message);
        $this->assertGuest();
        $response->assertRedirect();
    }

    public function test_the_lockout_message_is_arabic_in_arabic(): void
    {
        app()->setLocale('ar');
        $this->assertStringContainsString('ثانية', __('exceptions.access_throttled', ['seconds' => 42]));
        $this->assertStringContainsString('42', __('exceptions.access_throttled', ['seconds' => 42]));
    }

    public function test_the_limit_is_per_address_so_another_address_is_not_locked_by_it(): void
    {
        $this->account();
        User::factory()->withRole(Role::Owner)->create(['email' => 'other@example.test', 'password' => self::PASSWORD]);
        for ($try = 0; $try < (int) config('rbac.login.max_attempts'); $try++) {
            $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => 'wrong '.$try]);
        }

        $this->post(route('login.attempt'), ['email' => 'other@example.test', 'password' => self::PASSWORD])->assertRedirect(route('home', [], false));
        $this->assertAuthenticated();
    }

    public function test_one_address_cannot_dodge_the_limit_by_rotating_the_email(): void
    {
        $limit = (int) config('rbac.login.max_attempts_per_ip');
        for ($try = 0; $try < $limit; $try++) {
            $this->post(route('login.attempt'), ['email' => "guess{$try}@example.test", 'password' => 'x']);
        }
        $this->account();

        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD])->assertSessionHasErrors('credentials');
        $this->assertGuest();
    }

    public function test_a_successful_sign_in_clears_the_failed_tries_so_the_budget_starts_again(): void
    {
        $this->account();
        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => 'wrong']);
        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD]);
        $this->post(route('logout'));

        for ($try = 0; $try < (int) config('rbac.login.max_attempts') - 1; $try++) {
            $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => 'wrong']);
        }
        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD])->assertRedirect(route('home', [], false));
    }

    public function test_the_form_is_validated_without_hinting_whether_an_account_exists(): void
    {
        $this->post(route('login.attempt'), ['email' => '', 'password' => ''])->assertSessionHasErrors(['email', 'password']);
        $this->post(route('login.attempt'), ['email' => 'not-an-email', 'password' => 'x'])->assertSessionHasErrors('email');
    }

    public function test_the_password_is_stored_hashed_and_never_in_the_clear(): void
    {
        $user = $this->account();
        $stored = (string) DB::table('users')->where('id', $user->id)->value('password');

        $this->assertNotSame(self::PASSWORD, $stored);
        $this->assertTrue(Hash::check(self::PASSWORD, $stored));
        $this->assertStringStartsWith('$2y$', $stored);
        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    public function test_role_is_not_mass_assignable(): void
    {
        // The tenant is not mass assignable either (U-04): it is set by hand, the way CreateUserAction does.
        $user = (new User(['name' => 'Sneaky', 'email' => 'sneaky@example.test', 'password' => 'whatever-long-password', 'role' => 'owner', 'tenant_id' => 'ignored']))
            ->forceFill(['tenant_id' => $this->ownTenant()->id]);
        $user->save();

        $this->assertNull($user->fresh()->role);
    }

    public function test_signing_out_ends_the_session_and_renews_the_token(): void
    {
        $user = $this->account();
        $this->actingAs($user);
        $this->withSession(['_token' => 'old-token', 'keep' => 'me']);

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNull(session('keep'));
        $this->assertNotSame('old-token', session()->token());
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_a_visitor_cannot_sign_out_and_a_signed_in_user_is_sent_home_from_the_sign_in_screen(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->actingAs($this->account());
        $this->get(route('login'))->assertRedirect(route('home'));
    }

    public function test_an_account_disabled_while_signed_in_is_signed_out_on_its_next_request(): void
    {
        $user = $this->account();
        $this->actingAs($user)->get('/')->assertOk();

        $user->forceFill(['disabled_at' => now()])->save();

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_account_without_a_role_cannot_open_anything(): void
    {
        $user = $this->account();
        $user->forceFill(['role' => null])->save();

        $this->actingAs($user)->get('/')->assertRedirect(route('login'));
    }
}
