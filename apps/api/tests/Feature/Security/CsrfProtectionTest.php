<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** U-06 (A01/A05): a state-changing browser request without the CSRF token is refused (419). Laravel skips the check under the testing env, so these run as "production". */
class CsrfProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['env'] = 'production';
    }

    public function test_a_post_without_a_token_is_refused(): void
    {
        $this->put('/settings/theme', ['preference' => 'dark'])->assertStatus(419);
        $this->post(route('coa.store'), [])->assertStatus(419);
        $this->delete('/packaging/boms/'.fake()->uuid().'/image')->assertStatus(419);
    }

    public function test_a_wrong_token_is_refused_and_the_right_one_passes_the_gate(): void
    {
        $this->withSession(['_token' => 'right-token'])->put('/settings/theme', ['preference' => 'dark'], ['X-CSRF-TOKEN' => 'wrong-token'])->assertStatus(419);

        $this->withSession(['_token' => 'right-token'])->put('/settings/theme', ['preference' => 'dark'], ['X-CSRF-TOKEN' => 'right-token'])->assertRedirect();
    }

    public function test_the_assistant_json_routes_need_the_token_too(): void
    {
        config(['assistant.enabled' => true]);

        $this->postJson('/api/assistant/consent', [])->assertStatus(419);
    }

    public function test_sign_in_and_sign_out_need_the_token_too(): void
    {
        $this->post(route('login.attempt'), ['email' => 'a@example.test', 'password' => 'x'])->assertStatus(419);
        $this->post(route('logout'))->assertStatus(419);
        $this->post(route('users.store'), [])->assertStatus(419);
    }

    public function test_the_sanad_device_api_has_no_session_and_answers_by_its_bearer_token_instead(): void
    {
        $this->postJson('/api/sanad/v1/changes', [])->assertUnauthorized();
    }
}
