<?php

/*
| Plans and the features each one unlocks (W-01). One map, read by one middleware (App\Http\Middleware\EnforceLicensedPlan) and by the
| license screen; nothing about a plan is written anywhere else.
|
| The three plans are the owner's own wording in queue item W-01: free = the calculators, professional = formulas + tiers + compliance,
| factory = production + lots + several users. Which screen belongs to which feature below is a PROPOSAL the owner confirms
| (orchestration/HUMAN-TODO.md, W-01): the owner named the three bundles, not every route.
|
| Prices (W-01 pricing, 2026-12-04): OWNER-DELEGATED PROPOSAL, not a market-proven figure. The owner delegated the pricing to the assistant on
| 2026-12-04 ("near / above / below the competitor by your judgement, we are a new product"); the figures below are that judgement, derived in
| plan/02-specs/pricing.md against the competitor numbers in plan/00-research/03-competitor-pricing.md, and flagged for the owner's review
| in orchestration/HUMAN-TODO.md. Prices are DECIMAL STRINGS (never floats) in `currency`, keyed by billing period (App\Enums\License\BillingPeriod);
| a period that is not offered is null, never 0. The prices EXCLUDE VAT: owner decision 2026-12-07 (orchestration/OWNER-DECISIONS.md items 3 and 13: Professional
| 199/month and 1,990/year, Factory 399/month and 3,990/year, before the 14% VAT, internal trade only). The screen says "excluding VAT"; no VAT amount is
| computed here (the 14% is the tax regime's, config/tax.php).
| What an annual payment saves is computed by App\Support\License\PlanPricing.
| `trial_days` is carried by the signed license itself: a trial is a license whose `expires_at` is `issued_at` + trial_days, so it ends by itself
| (the competitor activates a 7-day trial by hand).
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

    /* ISO code of every price below. Excluding VAT (see the header). */
    'currency' => 'EGP',

    /*
    | First-year introductory pricing: a customer keeps the price they signed up at for their first year. `review_date` is the date the owner
    | will review the prices; null = not decided (HUMAN-TODO W-01). No date is invented.
    */
    'introductory' => [
        'first_year_lock' => true,
        'review_date' => null,
    ],

    /*
    | Offers that are planned but not on sale: not plans (no features, no license can carry them). The offline lifetime licence (one payment,
    | one device) needs the Electron offline build (S-09); its price stays null until then (HUMAN-TODO W-01).
    */
    'planned_offers' => [
        'offline_lifetime' => ['price' => null, 'requires' => 'S-09'],
    ],

    'plans' => [
        'free' => [
            'includes' => [],
            'features' => ['calculators'],
            'prices' => ['monthly' => '0', 'annual' => '0'],
            'trial_days' => null,
        ],
        'professional' => [
            'includes' => ['free'],
            'features' => ['formulas', 'costing', 'tiers', 'compliance', 'lab', 'data_quality', 'assistant'],
            'prices' => ['monthly' => '199', 'annual' => '1990'],
            'trial_days' => 14,
        ],
        'factory' => [
            'includes' => ['professional'],
            'features' => ['production', 'lot_trace', 'multi_user'],
            'prices' => ['monthly' => '399', 'annual' => '3990'],
            'trial_days' => 14,
        ],
    ],

    'features' => [
        'calculators' => ['routes' => ['calculators.*']],
        'formulas' => ['routes' => ['formulas.*', 'materials.*', 'families.*', 'templates.*', 'starting-points.*', 'packaging.*', 'exports.*', 'sync.*']],
        'costing' => ['routes' => ['shipments.*', 'shipping-documents.*', 'price-lists.*', 'price-ladder.*', 'settings.exchange-rates.*']],
        'tiers' => ['routes' => ['tiers.*']],
        'compliance' => ['routes' => ['compliance.*', 'eda.*', 'coa.*']],
        'lab' => ['routes' => ['lab.*']],
        'data_quality' => ['routes' => ['data-quality.*', 'data-qa.*', 'measurements.*', 'reference-data.*']],
        'assistant' => ['routes' => ['assistant.*']],
        'lot_trace' => ['routes' => ['production.trace', 'production.batches.*', 'production.batch-costs.*', 'production.deviations.*']],
        'production' => ['routes' => ['production.*']],
        /* Several signed-in users: there are no screens for it yet (accounts and roles are U-01), so it maps to no route; it is carried in the license for when they exist. */
        'multi_user' => ['routes' => []],
    ],

    'always_open' => [
        'home', 'coming-soon', 'terms.*', 'settings.theme', 'settings.nav-layout', 'settings.locale', 'settings.display-currency', 'settings.license.*',
        'landing.*', 'login', 'login.attempt', 'two-factor.*', 'account.*', 'logout', 'users.*', 'system.health', 'health.*', 'sources.*', 'substances.*', 'sanad.*', 'mock.sanad.*', 'dev.*',
        // The desktop sync API authenticates by the signed licence itself and checks the `formulas` feature there (V-07).
        'api.sync.*',
    ],
];
