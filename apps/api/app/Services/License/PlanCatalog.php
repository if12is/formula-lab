<?php

namespace App\Services\License;

use Illuminate\Support\Str;

/** Read side of config/plans.php: the plans, their features (with `includes` resolved) and which feature a route belongs to. */
final class PlanCatalog
{
    /** @return list<string> */
    public function planKeys(): array
    {
        return array_keys((array) config('plans.plans'));
    }

    /** @return list<string> */
    public function featureKeys(): array
    {
        return array_keys((array) config('plans.features'));
    }

    public function fallbackPlan(): string
    {
        return (string) config('plans.fallback_plan');
    }

    /**
     * Every feature of a plan, the plans it includes first, in the order of config plans.features.
     *
     * @return list<string>
     */
    public function featuresOfPlan(string $plan): array
    {
        $own = (array) config("plans.plans.{$plan}.features", []);
        $included = [];
        foreach ((array) config("plans.plans.{$plan}.includes", []) as $parent) {
            $included = [...$included, ...$this->featuresOfPlan($parent)];
        }

        $all = array_values(array_unique([...$included, ...$own]));

        return array_values(array_filter($this->featureKeys(), fn (string $feature): bool => in_array($feature, $all, true)));
    }

    /** The cheapest (first listed) plan that carries the feature, or null when none does. */
    public function lowestPlanWith(string $feature): ?string
    {
        foreach ($this->planKeys() as $plan) {
            if (in_array($feature, $this->featuresOfPlan($plan), true)) {
                return $plan;
            }
        }

        return null;
    }

    /** The feature a route name belongs to (first match in config order), or null when it is open or unmapped. */
    public function featureForRoute(?string $routeName): ?string
    {
        if ($routeName === null || $routeName === '' || $this->isAlwaysOpen($routeName)) {
            return null;
        }

        foreach ((array) config('plans.features') as $feature => $definition) {
            if (Str::is((array) ($definition['routes'] ?? []), $routeName)) {
                return $feature;
            }
        }

        return null;
    }

    public function isAlwaysOpen(string $routeName): bool
    {
        return Str::is((array) config('plans.always_open'), $routeName);
    }

    public function planLabel(string $plan): string
    {
        return __("license.plans.{$plan}");
    }

    public function featureLabel(string $feature): string
    {
        return __("license.features.{$feature}");
    }
}
