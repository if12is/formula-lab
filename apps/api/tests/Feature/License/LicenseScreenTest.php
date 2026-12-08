<?php

namespace Tests\Feature\License;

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
            ->where('pricing.currency', 'EGP')
            ->where('pricing.first_year_lock', true)
            ->where('pricing.review_date', null)
            ->where('plannedOffers.0.key', 'offline_lifetime')
            ->where('plannedOffers.0.price', null)
            ->where('plans.1.key', 'professional')
            ->where('plans.1.price_options.0.period', 'monthly')
            ->where('plans.1.price_options.0.amount', '199')
            ->where('plans.1.price_options.0.saving', null)
            ->where('plans.1.price_options.1.period', 'annual')
            ->where('plans.1.price_options.1.amount', '1990')
            ->where('plans.1.price_options.1.saving.saving', '398')
            ->where('plans.1.price_options.1.saving.saving_percent', '16.667')
            ->where('plans.1.trial_days', 14)
            ->where('plans.2.price_options.1.amount', '3990')
            ->where('plans.2.price_options.1.saving.saving', '798')
            ->where('plans.2.price_options.1.saving.saving_percent', '16.667')
            ->where('plans.0.price_options.1.saving', null)
            ->where('plans.0.trial_applies', false)
            ->where('plans.1.trial_applies', true));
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
        // U-01: only the owner opens this screen, so the role without the price group is made by taking the group off the owner's role.
        config(['field_visibility.roles.owner' => ['cost', 'percentage']]);

        $this->get(route('settings.license.show'))->assertInertia(fn (Assert $page) => $page
            ->where('plans.0.key', 'free')
            ->missing('plans.0.price_options')
            ->missing('plans.1.price_options')
            ->where('plans.1.trial_days', 14));
    }

    public function test_a_trial_is_just_a_signed_license_that_ends_by_itself_after_the_trial_days(): void
    {
        $days = (int) config('plans.plans.professional.trial_days');
        $issued = CarbonImmutable::parse('2026-12-04T00:00:00Z');
        $trial = $this->signedLicense('professional', issuedAt: $issued->format('Y-m-d\TH:i:s\Z'), expiresAt: $issued->addDays($days)->format('Y-m-d\TH:i:s\Z'));
        $this->installLicense($trial);

        CarbonImmutable::setTestNow($issued->addDays($days)->subSecond());
        $this->get(route('settings.license.show'))->assertInertia(fn (Assert $page) => $page->where('status.value', 'valid')->where('effective.plan', 'professional'));

        CarbonImmutable::setTestNow($issued->addDays($days));
        $this->get(route('settings.license.show'))->assertInertia(fn (Assert $page) => $page->where('status.value', 'expired')->where('effective.plan', 'free'));
    }
}
