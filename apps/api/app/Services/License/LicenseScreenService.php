<?php

namespace App\Services\License;

/** What the /settings/license screen shows: the status of the installed license, the plans and the features each carries. */
final class LicenseScreenService
{
    public function __construct(private readonly LicenseService $licenses, private readonly PlanCatalog $catalog) {}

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
                'price' => config("plans.plans.{$plan}.price"),
                'trial_days' => config("plans.plans.{$plan}.trial_days"),
            ], $this->catalog->planKeys()),
            'installedPath' => config('license.path'),
        ];
    }

    /** @return array{key: string, label: string}|null */
    private function plan(?string $plan): ?array
    {
        return $plan === null ? null : ['key' => $plan, 'label' => $this->catalog->planLabel($plan)];
    }
}
