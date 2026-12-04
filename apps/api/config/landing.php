<?php

/*
| The public landing page (W-05, route /welcome). What it may SAY is bounded here, so a claim cannot drift away from the repository:
|
|  - `features`   one card per thing the product really does. `evidence` lists repository paths (relative to the repository root) that prove it;
|                 a test fails when a path is missing. `status` is `available` or `coming_soon`: nothing that is not built is sold as built
|                 (the offline desktop and Android apps are `coming_soon`: apps/desktop and apps/mobile hold a README and a package.json only).
|  - `comparison` the "us versus common alternatives" table. The other side is NEVER named on the page. Every statement about them carries
|                 `evidence`, a literal quote of the research file `research.file` (a test fails when the quote is not in the file), and says "not listed
|                 in their public pages" where all we know is that a thing is not mentioned, never "they do not have it". `ours_evidence` are repository paths.
|  - `contact`    where the call-to-action goes. Both are NULL until the owner decides (HUMAN-TODO W-05): no number or address is invented, and with both
|                 null the button is shown disabled with a sentence saying so.
|
| The text of every card and cell is in lang/<locale>/landing.php under the same keys. Our prices are not here: they are read from config/plans.php
| through PlanOverviewService, so there is one price list. The competitor figures below are copied from the research file (read 2026-12-04), not ours.
*/
return [
    'contact' => [
        /* International format, digits only, no "+" or spaces (e.g. 20100...). Used as https://wa.me/<digits>. */
        'whatsapp' => env('LANDING_WHATSAPP'),
        'email' => env('LANDING_CONTACT_EMAIL'),
    ],

    'research' => [
        /* Repository path (from the repository root) of the competitor research, and the date its public pages were read. */
        'file' => 'plan/00-research/03-competitor-pricing.md',
        'date' => '2026-12-04',
        /* The plan of ours the price rows are set against. */
        'compared_plan' => 'professional',
    ],

    /* The plan card that carries the highlight (a layout choice, not a claim about customers). */
    'highlighted_plan' => 'professional',

    'features' => [
        ['key' => 'engine', 'status' => 'available', 'evidence' => ['packages/engine/src/core/result.ts', 'packages/engine/src/calculate.ts']],
        ['key' => 'costing', 'status' => 'available', 'evidence' => ['packages/engine/src/landed', 'apps/api/routes/landed.php', 'apps/api/routes/ladder.php', 'apps/api/database/migrations/2026_11_21_500000_create_tax_regimes_table.php']],
        ['key' => 'tiers', 'status' => 'available', 'evidence' => ['packages/optimizer/src/optimize.ts', 'apps/api/routes/tiers.php']],
        ['key' => 'compliance', 'status' => 'available', 'evidence' => ['packages/engine/src/compliance/ifra.ts', 'apps/api/routes/compliance.php', 'apps/api/routes/coa.php', 'apps/api/routes/eda.php']],
        ['key' => 'lab', 'status' => 'available', 'evidence' => ['apps/api/routes/lab.php']],
        ['key' => 'production', 'status' => 'available', 'evidence' => ['apps/api/routes/production.php', 'packages/engine/src/trace']],
        ['key' => 'assistant', 'status' => 'available', 'evidence' => ['apps/api/app/Support/Assistant/NumberGuard.php']],
        ['key' => 'calculators', 'status' => 'available', 'evidence' => ['apps/api/routes/calculators.php']],
        ['key' => 'sanad', 'status' => 'available', 'evidence' => ['apps/api/app/Integrations/Sanad/SanadClient.php', 'apps/api/app/Services/Sanad/SanadOutboxService.php']],
        ['key' => 'offline', 'status' => 'coming_soon', 'evidence' => ['apps/desktop/README.md', 'apps/mobile/README.md']],
    ],

    /*
    | ours_state:   yes | no | soon | neutral        theirs_state: yes | no | not_listed | neutral
    | `kind` price: the cells are numbers read from plans.php (ours) and `theirs` (copied from the research file); the gap is computed by PlanPricing::below.
    */
    'comparison' => [
        ['key' => 'price_monthly', 'kind' => 'price', 'period' => 'monthly', 'theirs' => '249', 'theirs_state' => 'neutral', 'evidence' => '"monthlyPrice":249', 'ours_evidence' => ['apps/api/config/plans.php']],
        ['key' => 'price_annual', 'kind' => 'price', 'period' => 'annual', 'theirs' => '2249', 'theirs_state' => 'neutral', 'evidence' => '"annualDiscountPrice":2249', 'ours_evidence' => ['apps/api/config/plans.php']],
        ['key' => 'trial', 'ours_state' => 'neutral', 'theirs_state' => 'neutral', 'evidence' => 'free trial of one week, requested from inside the app and activated manually by admin', 'ours_evidence' => ['apps/api/config/plans.php', 'apps/api/app/Console/Commands/LicenseIssueCommand.php']],
        ['key' => 'licence', 'ours_state' => 'neutral', 'theirs_state' => 'neutral', 'evidence' => 'one payment, one device, permanent licence', 'ours_evidence' => ['apps/api/config/plans.php', 'apps/api/app/Services/License/LicenseService.php']],
        ['key' => 'optimizer', 'ours_state' => 'yes', 'theirs_state' => 'not_listed', 'evidence' => 'formulation, calculation, analysis, batches and inventory', 'ours_evidence' => ['packages/optimizer/src/optimize.ts']],
        ['key' => 'landed', 'ours_state' => 'yes', 'theirs_state' => 'not_listed', 'evidence' => 'formulation, calculation, analysis, batches and inventory', 'ours_evidence' => ['packages/engine/src/landed', 'apps/api/database/migrations/2026_11_21_300000_create_exchange_rates_table.php']],
        ['key' => 'compliance', 'ours_state' => 'yes', 'theirs_state' => 'not_listed', 'evidence' => 'formulation, calculation, analysis, batches and inventory', 'ours_evidence' => ['packages/engine/src/compliance/ifra.ts', 'apps/api/routes/coa.php', 'apps/api/routes/eda.php']],
        ['key' => 'assistant', 'ours_state' => 'yes', 'theirs_state' => 'not_listed', 'evidence' => 'formulation, calculation, analysis, batches and inventory', 'ours_evidence' => ['apps/api/app/Support/Assistant/NumberGuard.php']],
        ['key' => 'inventory', 'ours_state' => 'no', 'theirs_state' => 'yes', 'evidence' => 'formulation, calculation, analysis, batches and inventory', 'ours_evidence' => ['apps/api/app/Integrations/Sanad/SanadClient.php']],
        ['key' => 'library', 'ours_state' => 'no', 'theirs_state' => 'yes', 'evidence' => 'access to formulas available to subscribers in the public formula library', 'ours_evidence' => []],
        ['key' => 'sync', 'ours_state' => 'no', 'theirs_state' => 'yes', 'evidence' => 'manual, secure sync of company data', 'ours_evidence' => []],
        ['key' => 'apps', 'ours_state' => 'soon', 'theirs_state' => 'yes', 'evidence' => 'desktop for Windows and macOS; Android download', 'ours_evidence' => ['apps/desktop/README.md', 'apps/mobile/README.md']],
        ['key' => 'ads', 'ours_state' => 'yes', 'theirs_state' => 'neutral', 'evidence' => 'advertising section for suppliers/manufacturers', 'ours_evidence' => []],
    ],
];
