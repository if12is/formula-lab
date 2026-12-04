<?php

/*
| Plans and the features each one unlocks (W-01). One map, read by one middleware (App\Http\Middleware\EnforceLicensedPlan) and by the
| license screen; nothing about a plan is written anywhere else.
|
| The three plans are the owner's own wording in queue item W-01: free = the calculators, professional = formulas + tiers + compliance,
| factory = production + lots + several users. Which screen belongs to which feature below is a PROPOSAL the owner confirms
| (orchestration/HUMAN-TODO.md, W-01): the owner named the three bundles, not every route.
|
| Prices, billing periods and trial lengths are NOT decided: they stay null here (HUMAN-TODO W-01) and the screen says so; no number is invented.
|
| `features`  the feature keys a plan adds on top of the plans it `includes`.
| `routes`    route-name patterns (`*` wildcard, as Str::is) of one feature. The FIRST feature (in the order below) whose pattern matches a
|             route name decides, so a narrower feature (lot trace) is listed before the broader one (production).
| `always_open` route names no plan gates: the shell, preferences, health probes, the license screen itself, shared reference lookups, and
|             the machine endpoints (Sanad, mocks, dev) which authenticate by their own means. A test fails for a named route that is in
|             neither a feature nor this list, so a new screen cannot silently escape the plan map.
*/
return [
    /* What a visitor gets while enforcement is on and there is no valid license (none installed, unreadable, tampered, expired...). */
    'fallback_plan' => 'free',

    'plans' => [
        'free' => [
            'includes' => [],
            'features' => ['calculators'],
            'price' => null,
            'billing_period' => null,
            'trial_days' => null,
        ],
        'professional' => [
            'includes' => ['free'],
            'features' => ['formulas', 'costing', 'tiers', 'compliance', 'lab', 'data_quality', 'assistant'],
            'price' => null,
            'billing_period' => null,
            'trial_days' => null,
        ],
        'factory' => [
            'includes' => ['professional'],
            'features' => ['production', 'lot_trace', 'multi_user'],
            'price' => null,
            'billing_period' => null,
            'trial_days' => null,
        ],
    ],

    'features' => [
        'calculators' => ['routes' => ['calculators.*']],
        'formulas' => ['routes' => ['formulas.*', 'materials.*', 'families.*', 'templates.*', 'starting-points.*', 'packaging.*', 'exports.*']],
        'costing' => ['routes' => ['shipments.*', 'shipping-documents.*', 'price-lists.*', 'price-ladder.*', 'settings.exchange-rates.*']],
        'tiers' => ['routes' => ['tiers.*']],
        'compliance' => ['routes' => ['compliance.*', 'eda.*', 'coa.*']],
        'lab' => ['routes' => ['lab.*']],
        'data_quality' => ['routes' => ['data-quality.*', 'data-qa.*', 'measurements.*']],
        'assistant' => ['routes' => ['assistant.*']],
        'lot_trace' => ['routes' => ['production.trace', 'production.batches.*', 'production.batch-costs.*', 'production.deviations.*']],
        'production' => ['routes' => ['production.*']],
        /* Several signed-in users: there are no screens for it yet (accounts and roles are U-01), so it maps to no route; it is carried in the license for when they exist. */
        'multi_user' => ['routes' => []],
    ],

    'always_open' => [
        'home', 'coming-soon', 'terms.*', 'settings.theme', 'settings.nav-layout', 'settings.locale', 'settings.display-currency', 'settings.license.*',
        'system.health', 'health.*', 'sources.*', 'substances.*', 'sanad.*', 'mock.sanad.*', 'dev.*',
    ],
];
