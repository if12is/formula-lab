<?php

namespace Tests;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    /**
     * U-01: every screen is behind sign-in, so a test that uses the database starts signed in as an owner (the role that may open everything), and
     * the many screen tests need no sign-in line. A test of sign-in, of a role, or of the signed-out visitor sets this to false (or calls actingAs).
     */
    protected bool $signedInAsOwner = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Views render without the Vite manifest, so tests do not depend on a frontend build.
        $this->withoutVite();

        // U-09: the licence clock guard keeps a high-water mark on disk; every test gets its own so none inherits another test's "latest time seen".
        $highWater = sys_get_temp_dir().'/fl-license-hw-'.bin2hex(random_bytes(6)).'.txt';
        config(['license.high_water_path' => $highWater]);
        $this->beforeApplicationDestroyed(fn () => @unlink($highWater));

        if ($this->signedInAsOwner && $this->usesDatabase()) {
            $this->actingAs(User::factory()->owner()->create());
        }
    }

    /**
     * Switching to another account inside one test starts a fresh session, as a real sign-in does: the session guard (`auth.session`) would otherwise
     * see the password hash of the previous account in the session and sign the new one out.
     *
     * @param  string|null  $guard
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $current = $this->app['auth']->guard($guard)->user();

        if ($current !== null && $current->getAuthIdentifier() !== $user->getAuthIdentifier()) {
            $this->flushSession();
        }

        return parent::actingAs($user, $guard);
    }

    /**
     * U-04: the tenant of the signed-in owner (the Default tenant). A fixture that builds "the tenant's" data uses this, so the owner of the test sees it; a test of
     * isolation makes its other tenant with Tenant::factory().
     */
    protected function ownTenant(): Tenant
    {
        return app(EnsureDefaultTenantAction::class)();
    }

    private function usesDatabase(): bool
    {
        $traits = class_uses_recursive($this);

        return isset($traits[RefreshDatabase::class]) || isset($traits[DatabaseTransactions::class]) || isset($traits[DatabaseMigrations::class]);
    }

    /**
     * Asserts that the callback throws an instance of the class (optionally with the text in its message).
     *
     * @param  class-string<Throwable>  $class
     */
    protected function assertThrowsException(string $class, callable $callback, ?string $messageContains = null): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            $this->assertInstanceOf($class, $exception);

            if ($messageContains !== null) {
                $this->assertStringContainsString($messageContains, $exception->getMessage());
            }

            return;
        }

        $this->fail("Failed asserting that {$class} was thrown.");
    }
}
