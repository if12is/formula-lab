<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\UserEventType;
use App\Models\User;
use App\Models\UserAccessEvent;
use App\Support\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * U-08: optional TOTP second factor. Off by default; the account owner turns it on from their own screen; when on, sign-in needs the code (throttled,
 * each code once), recovery codes are stored hashed and work once, turning it off needs the password or a code, every step is in the append-only trail.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    private const PASSWORD = 'correct horse battery';

    private function account(Role $role = Role::Chemist): User
    {
        return User::factory()->withRole($role)->create(['email' => 'amira@example.test', 'password' => self::PASSWORD]);
    }

    /** An account whose second factor is already on, with the given secret; returns the user. */
    private function accountWithTwoFactor(string $secret = 'JBSWY3DPEHPK3PXP', array $recoveryCodes = []): User
    {
        $user = $this->account();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => array_map(fn (string $code): string => Hash::make(str_replace('-', '', $code)), $recoveryCodes),
        ])->save();

        return $user->fresh();
    }

    private function codeAt(string $secret, int $stepOffset = 0): string
    {
        return Totp::code($secret, Totp::counterAt(time()) + $stepOffset);
    }

    private function passwordStep(): void
    {
        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD]);
    }

    /** @return list<UserEventType> */
    private function events(User $user): array
    {
        return UserAccessEvent::query()->where('user_id', $user->id)->orderBy('occurred_at')->orderBy('id')->get()->pluck('event')->all();
    }

    // ---- off by default -------------------------------------------------------------------------------------------------------------

    public function test_it_is_off_by_default_and_sign_in_needs_no_code(): void
    {
        $user = $this->account();

        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD])->assertRedirect(route('home', [], false));

        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->get(route('account.security'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Account/Security')
            ->where('twoFactor.enabled', false)
            ->where('twoFactor.pending', null)
            ->where('recoveryCodes', null));
    }

    public function test_every_role_can_open_its_own_security_screen(): void
    {
        foreach ([Role::Owner, Role::Chemist, Role::Production, Role::Accountant] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())->get(route('account.security'))->assertOk();
        }
    }

    public function test_the_security_screen_needs_sign_in(): void
    {
        $this->get(route('account.security'))->assertRedirect(route('login'));
        $this->post(route('account.two-factor.begin'))->assertRedirect(route('login'));
    }

    // ---- setup ----------------------------------------------------------------------------------------------------------------------

    public function test_starting_setup_stores_an_encrypted_pending_secret_that_is_not_yet_on(): void
    {
        $user = $this->account();
        $this->actingAs($user);

        $this->post(route('account.two-factor.begin'))->assertRedirect();

        $secret = $user->fresh()->getAttribute('two_factor_secret');
        $this->assertSame(32, strlen($secret));
        $this->assertNotSame($secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'), 'the secret is encrypted at rest');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->get(route('account.security'))->assertInertia(fn (Assert $page) => $page
            ->where('twoFactor.enabled', false)
            ->where('twoFactor.pending.secret', $secret)
            ->where('twoFactor.pending.uri', fn (string $uri) => str_starts_with($uri, 'otpauth://totp/') && str_contains($uri, "secret={$secret}")));
    }

    public function test_the_secret_is_never_serialised_with_the_user(): void
    {
        $user = $this->accountWithTwoFactor();

        $array = $user->toArray();

        $this->assertArrayNotHasKey('two_factor_secret', $array);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $array);
    }

    public function test_a_wrong_confirmation_code_leaves_it_off(): void
    {
        $user = $this->account();
        $this->actingAs($user)->post(route('account.two-factor.begin'));

        $this->post(route('account.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors(['code' => __('exceptions.access_two_factor_invalid_code')]);

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_right_code_turns_it_on_and_shows_eight_recovery_codes_once_stored_as_hashes(): void
    {
        $user = $this->account();
        $this->actingAs($user)->post(route('account.two-factor.begin'));
        $secret = $user->fresh()->getAttribute('two_factor_secret');

        $this->post(route('account.two-factor.confirm'), ['code' => $this->codeAt($secret)])->assertRedirect()->assertSessionHas('recovery_codes');

        $fresh = $user->fresh();
        $this->assertTrue($fresh->hasTwoFactorEnabled());
        $plain = session('recovery_codes');
        $this->assertCount(8, $plain);
        $this->assertCount(8, $fresh->getAttribute('two_factor_recovery_codes'));
        foreach ($plain as $code) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]{5}-[a-z0-9]{5}$/', $code);
            $this->assertStringNotContainsString($code, DB::table('users')->where('id', $user->id)->value('two_factor_recovery_codes'));
        }
        $this->assertContains(UserEventType::TwoFactorEnabled, $this->events($user));

        $this->get(route('account.security'))->assertInertia(fn (Assert $page) => $page->where('twoFactor.enabled', true)->where('twoFactor.pending', null)->where('twoFactor.recoveryRemaining', 8)->has('recoveryCodes', 8));
        $this->get(route('account.security'))->assertInertia(fn (Assert $page) => $page->where('recoveryCodes', null));
    }

    public function test_setup_cannot_be_started_again_while_it_is_on_and_a_pending_one_can_be_cancelled(): void
    {
        $user = $this->accountWithTwoFactor();
        $this->actingAs($user)->post(route('account.two-factor.begin'))->assertSessionHas('error', __('exceptions.access_two_factor_already_enabled'));
        $this->assertSame('JBSWY3DPEHPK3PXP', $user->fresh()->getAttribute('two_factor_secret'));
        $this->delete(route('account.two-factor.cancel-setup'));
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled(), 'cancelling a setup never turns off a confirmed factor');

        $other = User::factory()->owner()->create();
        $this->actingAs($other)->post(route('account.two-factor.begin'));
        $this->assertNotNull($other->fresh()->getAttribute('two_factor_secret'));
        $this->delete(route('account.two-factor.cancel-setup'));
        $this->assertNull($other->fresh()->getAttribute('two_factor_secret'));
    }

    public function test_confirming_without_a_started_setup_is_refused(): void
    {
        $this->actingAs($this->account())->post(route('account.two-factor.confirm'), ['code' => '123456'])->assertSessionHasErrors(['code' => __('exceptions.access_two_factor_not_started')]);
    }

    // ---- sign-in --------------------------------------------------------------------------------------------------------------------

    public function test_a_right_password_alone_does_not_sign_in_an_account_with_it_on(): void
    {
        $this->accountWithTwoFactor();

        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
        $this->get('/formulas')->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/TwoFactorChallenge')->where('account', 'amira@example.test')->where('digits', 6));
    }

    public function test_the_right_code_completes_sign_in_with_a_fresh_session_and_records_it(): void
    {
        $user = $this->accountWithTwoFactor();
        $this->passwordStep();
        $before = session()->getId();

        $this->post(route('two-factor.verify'), ['code' => $this->codeAt('JBSWY3DPEHPK3PXP')])->assertRedirect(route('home', [], false));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId());
        $this->assertSame([UserEventType::SignedIn], $this->events($user));
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_a_wrong_code_signs_nobody_in_says_one_thing_and_is_recorded(): void
    {
        $user = $this->accountWithTwoFactor();
        $this->passwordStep();

        $this->from(route('two-factor.challenge'))->post(route('two-factor.verify'), ['code' => '000000'])
            ->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHasErrors(['code' => __('exceptions.access_two_factor_invalid_code')]);

        $this->assertGuest();
        $this->assertSame([UserEventType::TwoFactorFailed], $this->events($user));
    }

    public function test_a_code_works_once_so_a_seen_code_cannot_be_replayed(): void
    {
        $user = $this->accountWithTwoFactor();
        $code = $this->codeAt('JBSWY3DPEHPK3PXP');
        $this->passwordStep();
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('home', [], false));
        $this->post(route('logout'));
        $this->assertGuest();

        $this->passwordStep();
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();

        // The next time step's code is accepted (inside the one-step window), so a person is not locked out for 30 seconds.
        $this->post(route('two-factor.verify'), ['code' => $this->codeAt('JBSWY3DPEHPK3PXP', 1)])->assertRedirect(route('home', [], false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_code_more_than_one_step_away_is_refused(): void
    {
        $this->accountWithTwoFactor();
        $this->passwordStep();

        $this->post(route('two-factor.verify'), ['code' => $this->codeAt('JBSWY3DPEHPK3PXP', 5)])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once_and_is_consumed(): void
    {
        $user = $this->accountWithTwoFactor(recoveryCodes: ['abcde-23456', 'fghjk-78923']);
        $this->passwordStep();

        $this->post(route('two-factor.verify'), ['code' => 'ABCDE-23456'])->assertRedirect(route('home', [], false));

        $this->assertAuthenticatedAs($user);
        $this->assertCount(1, $user->fresh()->getAttribute('two_factor_recovery_codes'));
        $this->assertSame([UserEventType::RecoveryCodeUsed, UserEventType::SignedIn], $this->events($user));

        $this->post(route('logout'));
        $this->passwordStep();
        $this->post(route('two-factor.verify'), ['code' => 'abcde-23456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('two-factor.verify'), ['code' => 'fghjk78923'])->assertRedirect(route('home', [], false));
        $this->assertCount(0, $user->fresh()->getAttribute('two_factor_recovery_codes'));
    }

    public function test_guessing_codes_is_throttled_even_for_the_right_one_afterwards(): void
    {
        $this->accountWithTwoFactor();
        $this->passwordStep();
        for ($try = 0; $try < (int) config('rbac.two_factor.max_attempts'); $try++) {
            $this->post(route('two-factor.verify'), ['code' => '00000'.$try]);
        }

        $this->post(route('two-factor.verify'), ['code' => $this->codeAt('JBSWY3DPEHPK3PXP')]);

        $message = session('errors')->first('code');
        $this->assertSame(__('exceptions.access_throttled', ['seconds' => (int) preg_replace('/\D/', '', $message)]), $message);
        $this->assertGuest();
    }

    public function test_the_code_step_expires_and_sends_the_person_back_to_the_password(): void
    {
        $this->accountWithTwoFactor();
        $this->passwordStep();

        $this->travel((int) config('rbac.two_factor.pending_minutes') + 1)->minutes();

        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->post(route('two-factor.verify'), ['code' => $this->codeAt('JBSWY3DPEHPK3PXP')])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_code_screen_is_closed_without_a_password_step_and_back_forgets_it(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));

        $this->accountWithTwoFactor();
        $this->passwordStep();
        $this->delete(route('two-factor.cancel'))->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_an_account_disabled_after_the_password_step_is_not_signed_in(): void
    {
        $user = $this->accountWithTwoFactor();
        $this->passwordStep();
        $user->forceFill(['disabled_at' => now()])->save();

        $this->post(route('two-factor.verify'), ['code' => $this->codeAt('JBSWY3DPEHPK3PXP')])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_wrong_password_still_never_reaches_the_code_step(): void
    {
        $this->accountWithTwoFactor();

        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => 'nope'])->assertSessionHasErrors('credentials');
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    // ---- turning it off, new recovery codes ---------------------------------------------------------------------------------------

    public function test_turning_it_off_needs_the_password_or_a_code(): void
    {
        $user = $this->accountWithTwoFactor(recoveryCodes: ['abcde-23456']);
        $this->actingAs($user);

        $this->delete(route('account.two-factor.disable'), ['password' => 'wrong'])->assertSessionHasErrors(['disable' => __('exceptions.access_wrong_password')]);
        $this->delete(route('account.two-factor.disable'), ['code' => '000000'])->assertSessionHasErrors(['disable' => __('exceptions.access_two_factor_invalid_code')]);
        $this->delete(route('account.two-factor.disable'), [])->assertSessionHasErrors(['password', 'code']);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->delete(route('account.two-factor.disable'), ['password' => self::PASSWORD])->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertNull($fresh->getAttribute('two_factor_secret'));
        $this->assertNull($fresh->getAttribute('two_factor_recovery_codes'));
        $this->assertContains(UserEventType::TwoFactorDisabled, $this->events($user));
    }

    public function test_a_current_code_or_a_recovery_code_can_turn_it_off_too(): void
    {
        $user = $this->accountWithTwoFactor();
        $this->actingAs($user)->delete(route('account.two-factor.disable'), ['code' => $this->codeAt('JBSWY3DPEHPK3PXP')])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        $other = User::factory()->owner()->create();
        $other->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => [Hash::make('abcde23456')]])->save();
        $this->actingAs($other)->delete(route('account.two-factor.disable'), ['code' => 'abcde-23456'])->assertSessionHasNoErrors();
        $this->assertFalse($other->fresh()->hasTwoFactorEnabled());
    }

    public function test_after_it_is_off_sign_in_needs_no_code_again(): void
    {
        $user = $this->accountWithTwoFactor();
        $this->actingAs($user)->delete(route('account.two-factor.disable'), ['password' => self::PASSWORD]);
        $this->post(route('logout'));

        $this->post(route('login.attempt'), ['email' => 'amira@example.test', 'password' => self::PASSWORD])->assertRedirect(route('home', [], false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_guessing_the_password_when_turning_it_off_is_throttled(): void
    {
        $user = $this->accountWithTwoFactor();
        $this->actingAs($user);
        for ($try = 0; $try < (int) config('rbac.two_factor.max_attempts'); $try++) {
            $this->delete(route('account.two-factor.disable'), ['password' => 'wrong '.$try]);
        }

        $this->delete(route('account.two-factor.disable'), ['password' => self::PASSWORD]);

        $message = session('errors')->first('disable');
        $this->assertSame(__('exceptions.access_throttled', ['seconds' => (int) preg_replace('/\D/', '', $message)]), $message);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_new_recovery_codes_need_the_password_and_cancel_the_old_ones(): void
    {
        $user = $this->accountWithTwoFactor(recoveryCodes: ['abcde-23456']);
        $this->actingAs($user);

        $this->post(route('account.two-factor.recovery-codes'), ['password' => 'wrong'])->assertSessionHasErrors(['recovery' => __('exceptions.access_wrong_password')]);
        $this->assertCount(1, $user->fresh()->getAttribute('two_factor_recovery_codes'));

        $this->post(route('account.two-factor.recovery-codes'), ['password' => self::PASSWORD])->assertSessionHas('recovery_codes');

        $this->assertCount(8, session('recovery_codes'));
        $this->assertCount(8, $user->fresh()->getAttribute('two_factor_recovery_codes'));
        $this->assertFalse(Hash::check('abcde23456', $user->fresh()->getAttribute('two_factor_recovery_codes')[0]));
        $this->assertContains(UserEventType::RecoveryCodesRegenerated, $this->events($user));
    }

    public function test_new_recovery_codes_are_refused_while_it_is_off(): void
    {
        $this->actingAs($this->account())->post(route('account.two-factor.recovery-codes'), ['password' => self::PASSWORD])->assertSessionHasErrors(['recovery' => __('exceptions.access_two_factor_not_enabled')]);
    }

    // ---- the trail ------------------------------------------------------------------------------------------------------------------

    public function test_the_new_events_are_in_the_append_only_trail_and_have_labels_in_both_languages(): void
    {
        $user = $this->accountWithTwoFactor();
        $event = UserAccessEvent::query()->create(['user_id' => $user->id, 'actor_id' => $user->id, 'event' => UserEventType::TwoFactorEnabled, 'occurred_at' => now()]);

        $this->assertThrows(fn () => $event->forceFill(['reason' => 'x'])->save());
        $this->assertThrows(fn () => DB::table('user_access_events')->where('id', $event->id)->update(['reason' => 'x']));
        foreach (UserEventType::cases() as $case) {
            foreach (['ar', 'en'] as $locale) {
                app()->setLocale($locale);
                $this->assertNotSame('enums.user_event_type.'.$case->value, $case->label());
            }
        }
    }
}
