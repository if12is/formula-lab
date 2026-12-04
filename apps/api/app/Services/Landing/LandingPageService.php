<?php

namespace App\Services\Landing;

use App\Services\License\PlanCatalog;
use App\Services\License\PlanOverviewService;
use App\Support\License\PlanPricing;

/**
 * The props of the public landing page (W-05). Plans and prices come from PlanOverviewService (config/plans.php, exact decimal strings);
 * the cards and the comparison rows come from config/landing.php, whose text lives in lang/<locale>/landing.php. Nothing here writes a number.
 */
final class LandingPageService
{
    public function __construct(
        private readonly PlanOverviewService $overview,
        private readonly PlanCatalog $catalog,
        private readonly PlanPricing $pricing,
        private readonly LandingContactService $contact,
    ) {}

    /** @return array<string, mixed> */
    public function page(): array
    {
        return [
            'plans' => $this->plans(),
            'pricing' => $this->overview->pricing(),
            'plannedOffers' => $this->overview->plannedOffers(),
            'features' => array_map(fn (array $feature): array => ['key' => $feature['key'], 'status' => $feature['status']], (array) config('landing.features')),
            'comparison' => array_map(fn (array $row): array => $this->comparisonRow($row), (array) config('landing.comparison')),
            'research' => ['date' => config('landing.research.date'), 'comparedPlan' => $this->catalog->planLabel((string) config('landing.research.compared_plan'))],
            'contact' => $this->contact->cta(),
            'urls' => ['app' => route('home', [], false), 'terms' => route('terms.show', [], false)],
        ];
    }

    /**
     * Every feature of the catalogue on every plan (included or not), so a card can tick and dash. A feature with no screens yet (several users) is
     * flagged `coming_soon`, not sold as built.
     *
     * @return list<array<string, mixed>>
     */
    private function plans(): array
    {
        $all = $this->catalog->featureKeys();

        return array_map(function (array $plan) use ($all): array {
            $carried = $this->catalog->featuresOfPlan($plan['key']);
            $prices = collect($plan['price_options'])->keyBy('period');

            return [
                'key' => $plan['key'],
                'label' => $plan['label'],
                'monthly' => $prices['monthly']['amount'] ?? null,
                'annual' => $prices['annual']['amount'] ?? null,
                'saving' => $prices['annual']['saving'] ?? null,
                'highlighted' => $plan['key'] === config('landing.highlighted_plan'),
                'free' => $plan['price_options'] !== [] && collect($plan['price_options'])->every(fn (array $option): bool => $option['amount'] === '0'),
                'trial_days' => $plan['trial_applies'] ? $plan['trial_days'] : null,
                'features' => array_map(fn (string $feature): array => [
                    'key' => $feature,
                    'label' => $this->catalog->featureLabel($feature),
                    'included' => in_array($feature, $carried, true),
                    'coming_soon' => (array) config("plans.features.{$feature}.routes") === [],
                ], $all),
            ];
        }, $this->overview->plans());
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function comparisonRow(array $row): array
    {
        $out = [
            'key' => $row['key'],
            'kind' => $row['kind'] ?? 'text',
            'ours_state' => $row['ours_state'] ?? 'neutral',
            'theirs_state' => $row['theirs_state'] ?? 'neutral',
            // Numbers a row's sentence may carry (the trial length is the compared plan's own setting, never typed in the lang file).
            'params' => ['days' => config('plans.plans.'.config('landing.research.compared_plan').'.trial_days')],
        ];

        if ($out['kind'] === 'price') {
            $period = (string) $row['period'];
            $ours = config('plans.plans.'.config('landing.research.compared_plan').".prices.{$period}");
            $out['price'] = [
                'ours' => $ours,
                'theirs' => $row['theirs'],
                'currency' => config('plans.currency'),
                'below' => $this->pricing->below($ours, $row['theirs']),
            ];
        }

        return $out;
    }
}
