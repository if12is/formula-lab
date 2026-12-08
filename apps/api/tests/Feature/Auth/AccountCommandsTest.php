<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\UserEventType;
use App\Models\User;
use App\Models\UserAccessEvent;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** U-01: the first owner is made by a server command that asks for the password; no default password exists anywhere; recovery is a server command too. */
class AccountCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    protected function tearDown(): void
    {
        putenv('U01_TEST_PASSWORD');

        parent::tearDown();
    }

    public function test_seeding_the_database_creates_no_account_and_so_no_default_password(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::query()->count());
    }

    public function test_the_first_owner_is_created_with_a_password_from_the_environment_variable_named_by_the_option(): void
    {
        putenv('U01_TEST_PASSWORD=a long and private password');

        $this->artisan('user:create-owner', ['--name' => 'Hassan Owner', '--email' => 'Hassan@Example.test', '--password-env' => 'U01_TEST_PASSWORD'])->assertSuccessful();

        $owner = User::query()->firstOrFail();
        $this->assertSame([Role::Owner, 'hassan@example.test'], [$owner->roleEnum(), $owner->email]);
        $this->assertTrue(Hash::check('a long and private password', $owner->password));
        $this->assertSame(UserEventType::Created, UserAccessEvent::query()->firstOrFail()->event);
    }

    public function test_the_password_can_be_typed_at_a_hidden_prompt(): void
    {
        $this->artisan('user:create-owner', ['--name' => 'Hassan Owner', '--email' => 'hassan@example.test'])
            ->expectsQuestion(__('access.command.ask_password'), 'typed at the prompt!')
            ->expectsQuestion(__('access.command.ask_password_again'), 'typed at the prompt!')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('typed at the prompt!', User::query()->firstOrFail()->password));
    }

    public function test_two_different_passwords_at_the_prompt_create_nothing(): void
    {
        $this->artisan('user:create-owner', ['--name' => 'Hassan Owner', '--email' => 'hassan@example.test'])
            ->expectsQuestion(__('access.command.ask_password'), 'one long password')
            ->expectsQuestion(__('access.command.ask_password_again'), 'another long password')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_a_weak_password_is_refused(): void
    {
        putenv('U01_TEST_PASSWORD=short');

        $this->artisan('user:create-owner', ['--name' => 'Hassan Owner', '--email' => 'hassan@example.test', '--password-env' => 'U01_TEST_PASSWORD'])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_a_missing_environment_variable_means_no_password_and_nothing_is_created(): void
    {
        $this->artisan('user:create-owner', ['--name' => 'Hassan Owner', '--email' => 'hassan@example.test', '--password-env' => 'U01_TEST_PASSWORD'])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_it_refuses_once_an_owner_exists(): void
    {
        User::factory()->withRole(Role::Owner)->create();
        putenv('U01_TEST_PASSWORD=a long and private password');

        $this->artisan('user:create-owner', ['--name' => 'Second', '--email' => 'second@example.test', '--password-env' => 'U01_TEST_PASSWORD'])->assertFailed();

        $this->assertSame(1, User::query()->count());
    }

    public function test_set_password_replaces_the_password_ends_other_sessions_and_is_recorded_without_it(): void
    {
        $user = User::factory()->withRole(Role::Chemist)->create(['email' => 'amira@example.test', 'password' => 'the old password', 'remember_token' => 'remember-me']);
        putenv('U01_TEST_PASSWORD=the brand new password');

        $this->artisan('user:set-password', ['email' => 'AMIRA@example.test', '--password-env' => 'U01_TEST_PASSWORD'])->assertSuccessful();

        $user->refresh();
        $this->assertTrue(Hash::check('the brand new password', $user->password));
        $this->assertFalse(Hash::check('the old password', $user->password));
        $this->assertNull($user->remember_token);
        $event = UserAccessEvent::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(UserEventType::PasswordChanged, $event->event);
        $this->assertStringNotContainsString('brand new', json_encode($event->toArray()));
    }

    public function test_set_password_for_an_unknown_account_fails_without_creating_one(): void
    {
        putenv('U01_TEST_PASSWORD=the brand new password');

        $this->artisan('user:set-password', ['email' => 'nobody@example.test', '--password-env' => 'U01_TEST_PASSWORD'])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }
}
