<?php

namespace Tests\Feature\License;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\IssuesTestLicenses;
use Tests\TestCase;

/** U-09: the /settings/license screen. */
class LicenseScreenTest extends TestCase
{
    use IssuesTestLicenses;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-04T00:00:00Z');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_it_shows_a_valid_license_with_plan_expiry_and_the_feature_matrix(): void
    {
        $this->installLicense($this->signedLicense('professional'));

        $this->get(route('settings.license.show'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Settings/License')
            ->where('enforced', true)
            ->where('status.value', 'valid')
            ->where('license.tenant', 'Acme')
            ->where('license.plan', 'professional')
            ->where('license.expires_at', '2027-12-01T00:00:00Z')
            ->where('effective.from_license', true)
            ->where('features.0.key', 'calculators')
            ->where('features.0.in_license', true)
            ->where('features.9.key', 'production')
            ->where('features.9.in_license', false)
            ->where('features.9.minimum_plan.key', 'factory')
            ->has('plans', 3)
            ->where('plans.0.price', null));
    }

    public function test_without_a_license_it_says_so_and_names_the_fallback_plan(): void
    {
        $this->installLicense(null);

        $this->get(route('settings.license.show'))->assertInertia(fn (Assert $page) => $page
            ->where('status.value', 'missing')
            ->where('license', null)
            ->where('effective.plan', 'free')
            ->where('effective.from_license', false));
    }

    public function test_enforcement_off_is_reported_and_the_license_is_still_shown(): void
    {
        $this->installLicense($this->signedLicense('factory'), enforce: false);

        $this->get(route('settings.license.show'))->assertInertia(fn (Assert $page) => $page->where('enforced', false)->where('status.value', 'valid'));
    }

    public function test_an_expired_license_shows_what_it_was_and_why_it_is_not_valid(): void
    {
        $this->installLicense($this->signedLicense('factory', issuedAt: '2026-01-01T00:00:00Z', expiresAt: '2026-06-01T00:00:00Z'));

        $this->get(route('settings.license.show'))->assertInertia(fn (Assert $page) => $page
            ->where('status.value', 'expired')->where('license.plan', 'factory')->where('effective.plan', 'free'));
    }

    public function test_a_role_without_the_price_group_is_not_sent_the_plan_prices(): void
    {
        $this->installLicense($this->signedLicense('professional'));
        $user = User::factory()->create(['role' => 'production']);

        $this->actingAs($user)->get(route('settings.license.show'))->assertInertia(fn (Assert $page) => $page
            ->where('plans.0.key', 'free')
            ->missing('plans.0.price'));
    }
}
