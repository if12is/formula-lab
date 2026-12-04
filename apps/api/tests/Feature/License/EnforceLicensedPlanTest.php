<?php

namespace Tests\Feature\License;

use App\Support\License\LicenseFormat;
use App\Support\License\LicenseSigner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\IssuesTestLicenses;
use Tests\TestCase;

/** W-01/U-09: the plan is enforced by one middleware, off by default, with a translated upgrade page. */
class EnforceLicensedPlanTest extends TestCase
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

    public function test_enforcement_is_off_by_default_so_nothing_is_locked(): void
    {
        $this->assertFalse(config('license.enforce'));
        $this->get(route('production.orders.index'))->assertOk();
        $this->get(route('tiers.index'))->assertOk();
    }

    public function test_enforcement_off_ignores_even_a_bad_license(): void
    {
        $this->installLicense('garbage', enforce: false);

        $this->get(route('production.orders.index'))->assertOk();
    }

    public function test_with_enforcement_on_and_no_license_only_the_free_plan_works(): void
    {
        $this->installLicense(null);

        $this->get(route('calculators.index'))->assertOk();
        $this->get(route('home'))->assertOk();
        $this->get(route('settings.license.show'))->assertOk();
        $this->get(route('formulas.index'))->assertForbidden()->assertInertia(fn (Assert $page) => $page
            ->component('Errors/UpgradeRequired')
            ->where('feature.key', 'formulas')
            ->where('requiredPlan.key', 'professional')
            ->where('currentPlan.key', 'free'));
    }

    public function test_the_upgrade_page_is_translated_and_json_gets_a_403_message(): void
    {
        $this->installLicense(null);

        app()->setLocale('ar');
        $this->get(route('tiers.index'))->assertForbidden()->assertInertia(fn (Assert $page) => $page
            ->where('message', 'ميزة «الفئات والمُحسِّن» مش مشمولة في الترخيص الحالي.')
            ->where('requiredPlan.label', 'احترافي'));

        $this->getJson(route('tiers.index'))->assertForbidden()->assertJsonPath('feature', 'tiers');
    }

    public function test_a_professional_license_opens_formulas_tiers_and_compliance_but_not_production(): void
    {
        $this->installLicense($this->signedLicense('professional'));

        $this->get(route('formulas.index'))->assertOk();
        $this->get(route('tiers.index'))->assertOk();
        $this->get(route('compliance.index'))->assertOk();
        $this->get(route('production.orders.index'))->assertForbidden()->assertInertia(fn (Assert $page) => $page
            ->where('feature.key', 'production')->where('requiredPlan.key', 'factory')->where('currentPlan.key', 'professional'));
        $this->get(route('production.trace'))->assertForbidden();
    }

    public function test_a_factory_license_opens_production_and_lot_trace(): void
    {
        $this->installLicense($this->signedLicense('factory'));

        $this->get(route('production.orders.index'))->assertOk();
        $this->get(route('production.trace'))->assertOk();
    }

    public function test_the_features_in_the_signed_license_decide_not_the_plan_name(): void
    {
        $this->installLicense($this->signedLicense('professional', ['calculators', 'formulas']));

        $this->get(route('formulas.index'))->assertOk();
        $this->get(route('tiers.index'))->assertForbidden();
    }

    public function test_an_expired_license_falls_back_to_the_free_plan(): void
    {
        $this->installLicense($this->signedLicense('factory', expiresAt: '2026-12-03T00:00:00Z', issuedAt: '2026-11-01T00:00:00Z'));

        $this->get(route('calculators.index'))->assertOk();
        $this->get(route('production.orders.index'))->assertForbidden()->assertInertia(fn (Assert $page) => $page->where('currentPlan.key', 'free'));
    }

    public function test_a_tampered_license_grants_nothing(): void
    {
        $text = $this->signedLicense('free', ['calculators']);
        $this->installLicense(str_replace('"plan"', '"plan "', $text));
        // Editing the envelope text keeps the file readable; rebuild the real tamper below.
        $envelope = json_decode($text, true);
        $claims = json_decode(LicenseFormat::decode($envelope['payload']), true);
        $claims['features'] = ['calculators', 'production'];
        $envelope['payload'] = LicenseFormat::encode(json_encode($claims));
        $this->installLicense(json_encode($envelope));

        $this->get(route('production.orders.index'))->assertForbidden();
    }

    public function test_a_license_signed_with_the_wrong_key_grants_nothing(): void
    {
        $other = LicenseSigner::generateKeyPair();
        $this->installLicense($this->signedLicense('factory', secret: $other['secret']));

        $this->get(route('production.orders.index'))->assertForbidden();
    }

    public function test_the_machine_endpoints_and_probes_are_never_gated(): void
    {
        $this->installLicense(null);

        $this->getJson(route('health.live'))->assertOk();
    }
}
