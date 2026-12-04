<?php

namespace App\Services\License;

use App\Enums\License\BillingPeriod;
use App\Support\License\PlanPricing;

/**
 * The plans as a screen shows them (labels, prices per billing period, what an annual payment saves, the trial, the planned offers). One source
 * for the license screen (/settings/license) and the public landing page (/welcome): both read config/plans.php through here, so a price is
 * never written, rounded or computed anywhere else.
 */
final class PlanOverviewService
{
    public function __construct(private readonly PlanCatalog $catalog, private readonly PlanPricing $pricing) {}

    /** @return list<array<string, mixed>> */
    public function plans(): array
    {
        return array_map(fn (string $plan): array => [
            'key' => $plan,
            'label' => $this->catalog->planLabel($plan),
            'features' => array_map(fn (string $feature): string => $this->catalog->featureLabel($feature), $this->catalog->featuresOfPlan($plan)),
            'price_options' => $this->priceOptions($plan),
            'trial_days' => config("plans.plans.{$plan}.trial_days"),
            'trial_applies' => $plan !== $this->catalog->fallbackPlan(),
        ], $this->catalog->planKeys());
    }

    /** @return array{currency: mixed, first_year_lock: bool, review_date: mixed} */
    public function pricing(): array
    {
        return [
            'currency' => config('plans.currency'),
            'first_year_lock' => (bool) config('plans.introductory.first_year_lock'),
            'review_date' => config('plans.introductory.review_date'),
        ];
    }

    /** @return list<array{key: string, label: string, price: mixed, requires: mixed}> */
    public function plannedOffers(): array
    {
        return array_map(fn (string $offer): array => [
            'key' => $offer,
            'label' => __("license.offers.{$offer}"),
            'price' => config("plans.planned_offers.{$offer}.price"),
            'requires' => config("plans.planned_offers.{$offer}.requires"),
        ], array_keys((array) config('plans.planned_offers')));
    }

    /**
     * One entry per billing period the plan offers; the annual entry carries what it saves against twelve monthly payments (computed by PlanPricing).
     *
     * @return list<array<string, mixed>>
     */
    public function priceOptions(string $plan): array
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
}
