<?php

namespace Tests\Feature\License;

use App\Enums\License\BillingPeriod;
use App\Services\License\PlanCatalog;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** W-01: the config-driven plan map. */
class PlanCatalogTest extends TestCase
{
    private function catalog(): PlanCatalog
    {
        return app(PlanCatalog::class);
    }

    public function test_each_plan_carries_the_bundles_the_owner_named(): void
    {
        $free = $this->catalog()->featuresOfPlan('free');
        $pro = $this->catalog()->featuresOfPlan('professional');
        $factory = $this->catalog()->featuresOfPlan('factory');

        $this->assertSame(['calculators'], $free);
        $this->assertEqualsCanonicalizing(['calculators', 'formulas', 'costing', 'tiers', 'compliance', 'lab', 'data_quality', 'assistant'], $pro);
        $this->assertEqualsCanonicalizing([...$pro, 'production', 'lot_trace', 'multi_user'], $factory);
    }

    public function test_the_lowest_plan_with_a_feature(): void
    {
        $this->assertSame('free', $this->catalog()->lowestPlanWith('calculators'));
        $this->assertSame('professional', $this->catalog()->lowestPlanWith('tiers'));
        $this->assertSame('factory', $this->catalog()->lowestPlanWith('production'));
        $this->assertNull($this->catalog()->lowestPlanWith('nonexistent'));
    }

    public function test_a_narrower_feature_wins_over_the_broader_one_listed_after_it(): void
    {
        $this->assertSame('lot_trace', $this->catalog()->featureForRoute('production.trace'));
        $this->assertSame('lot_trace', $this->catalog()->featureForRoute('production.batches.show'));
        $this->assertSame('production', $this->catalog()->featureForRoute('production.orders.index'));
        $this->assertSame('compliance', $this->catalog()->featureForRoute('coa.index'));
        $this->assertSame('calculators', $this->catalog()->featureForRoute('calculators.show'));
        $this->assertNull($this->catalog()->featureForRoute('home'));
        $this->assertNull($this->catalog()->featureForRoute('settings.license.show'));
        $this->assertNull($this->catalog()->featureForRoute(null));
    }

    public function test_prices_are_decimal_strings_keyed_by_a_known_billing_period_and_the_owner_delegated_figures(): void
    {
        $this->assertSame('EGP', config('plans.currency'));
        $prices = [];
        foreach (config('plans.plans') as $plan => $definition) {
            foreach ($definition['prices'] as $period => $amount) {
                $this->assertContains($period, BillingPeriod::values(), "billing period of {$plan}");
                $this->assertIsString($amount, "price of {$plan}/{$period} is a string, never a float");
                $this->assertMatchesRegularExpression('/^\d+(\.\d+)?$/', $amount);
            }
            $prices[$plan] = $definition['prices'];
        }

        $this->assertSame(['monthly' => '0', 'annual' => '0'], $prices['free']);
        $this->assertSame(['monthly' => '199', 'annual' => '1990'], $prices['professional']);
        $this->assertSame(['monthly' => '399', 'annual' => '3990'], $prices['factory']);
    }

    public function test_trials_are_14_days_for_paid_plans_and_absent_for_free(): void
    {
        $this->assertNull(config('plans.plans.free.trial_days'));
        $this->assertSame(14, config('plans.plans.professional.trial_days'));
        $this->assertSame(14, config('plans.plans.factory.trial_days'));
    }

    public function test_the_review_date_and_the_offline_lifetime_price_stay_undecided(): void
    {
        $this->assertTrue(config('plans.introductory.first_year_lock'));
        $this->assertNull(config('plans.introductory.review_date'));
        $this->assertNull(config('plans.planned_offers.offline_lifetime.price'));
        $this->assertSame('S-09', config('plans.planned_offers.offline_lifetime.requires'));
        $this->assertNotContains('offline_lifetime', $this->catalog()->planKeys());
    }

    public function test_every_plan_feature_exists_and_every_feature_belongs_to_a_plan(): void
    {
        $inPlans = [];
        foreach ($this->catalog()->planKeys() as $plan) {
            $inPlans = [...$inPlans, ...$this->catalog()->featuresOfPlan($plan)];
        }

        $this->assertEqualsCanonicalizing($this->catalog()->featureKeys(), array_values(array_unique($inPlans)));
        $this->assertContains($this->catalog()->fallbackPlan(), $this->catalog()->planKeys());
    }

    public function test_every_named_route_is_in_a_feature_or_always_open_and_never_both(): void
    {
        $unclassified = [];
        $both = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if ($name === null || $name === '' || str_starts_with($name, 'generated::') || str_starts_with($name, 'ignition.') || str_starts_with($name, 'storage.')) {
                continue;
            }
            $open = $this->catalog()->isAlwaysOpen($name);
            $feature = null;
            foreach (config('plans.features') as $key => $definition) {
                if (Str::is($definition['routes'], $name)) {
                    $feature = $key;
                    break;
                }
            }
            if ($open && $feature !== null) {
                $both[] = $name;
            }
            if (! $open && $feature === null) {
                $unclassified[] = $name;
            }
        }

        $this->assertSame([], $both, 'in a feature AND always_open');
        $this->assertSame([], $unclassified, 'add these routes to a feature or to plans.always_open');
    }

    public function test_every_label_exists_in_both_locales(): void
    {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach ($this->catalog()->planKeys() as $plan) {
                $this->assertNotSame("license.plans.{$plan}", $this->catalog()->planLabel($plan));
            }
            foreach ($this->catalog()->featureKeys() as $feature) {
                $this->assertNotSame("license.features.{$feature}", $this->catalog()->featureLabel($feature));
            }
        }
    }
}
