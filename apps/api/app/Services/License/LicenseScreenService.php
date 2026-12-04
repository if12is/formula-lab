<?php

namespace App\Services\License;

use App\Enums\License\BillingPeriod;
use App\Support\License\PlanPricing;

/** What the /settings/license screen shows: the status of the installed license, the plans and the features each carries. */
final class LicenseScreenService
{
    public function __construct(private readonly LicenseService $licenses, private readonly PlanCatalog $catalog, private readonly PlanPricing $pricing) {}

    /** @return array<string, mixed> */
    public function screen(): array
    {
        $access = $this->licenses->access();
        $license = $access->check->license;

        return [
            'enforced' => $access->enforced,
            'status' => ['value' => $access->check->status->value, 'label' => $access->check->status->label(), 'valid' => $access->check->isValid()],
            'license' => $license === null ? null : [
                ...$license->toArray(),
                'plan_label' => in_array($license->plan, $this->catalog->planKeys(), true) ? $this->catalog->planLabel($license->plan) : $license->plan,
            ],
            'effective' => ['plan' => $access->plan, 'plan_label' => $this->catalog->planLabel($access->plan), 'from_license' => $access->fromLicense],
            'features' => array_map(fn (string $feature): array => [
                'key' => $feature,
                'label' => $this->catalog->featureLabel($feature),
                'minimum_plan' => $this->plan($this->catalog->lowestPlanWith($feature)),
                'in_license' => in_array($feature, $access->features, true),
                'routes_mapped' => (array) config("plans.features.{$feature}.routes") !== [],
            ], $this->catalog->featureKeys()),
            'plans' => array_map(fn (string $plan): array => [
                'key' => $plan,
                'label' => $this->catalog->planLabel($plan),
                'features' => array_map(fn (string $feature): string => $this->catalog->featureLabel($feature), $this->catalog->featuresOfPlan($plan)),
                'price_options' => $this->priceOptions($plan),
                'trial_days' => config("plans.plans.{$plan}.trial_days"),
                'trial_applies' => $plan !== $this->catalog->fallbackPlan(),
            ], $this->catalog->planKeys()),
            'pricing' => [
                'currency' => config('plans.currency'),
                'first_year_lock' => (bool) config('plans.introductory.first_year_lock'),
                'review_date' => config('plans.introductory.review_date'),
            ],
            'plannedOffers' => array_map(fn (string $offer): array => [
                'key' => $offer,
                'label' => __("license.offers.{$offer}"),
                'price' => config("plans.planned_offers.{$offer}.price"),
                'requires' => config("plans.planned_offers.{$offer}.requires"),
            ], array_keys((array) config('plans.planned_offers'))),
            'installedPath' => config('license.path'),
        ];
    }

    /**
     * One entry per billing period the plan offers; the annual entry carries what it saves against twelve monthly payments (computed by PlanPricing).
     *
     * @return list<array<string, mixed>>
     */
    private function priceOptions(string $plan): array
    {
        $prices = (array) config("plans.plans.{$plan}.prices", []);
        $options = [];
        foreach (BillingPeriod::cases() as $period) {
            $amount = $prices[$period->value] ?? null;
            $options[] = [
                'period' => $period->value,
                'label' => $period->label(),
                'amount' => $amount,
                'saving' => $period === BillingPeriod::Annual ? $this->pricing->annualSaving($prices[BillingPeriod::Monthly->value] ?? null, $amount) : null,
            ];
        }

        return $options;
    }

    /** @return array{key: string, label: string}|null */
    private function plan(?string $plan): ?array
    {
        return $plan === null ? null : ['key' => $plan, 'label' => $this->catalog->planLabel($plan)];
    }
}
