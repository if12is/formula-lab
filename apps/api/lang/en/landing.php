<?php

/*
| The public landing page (W-05), English. Same keys as lang/ar/landing.php. Same rules: nothing is claimed that is not built, no customer count,
| testimonial, certification or performance figure, no price written here, and the alternatives are never named.
*/
return [
    'page_title' => 'The deterministic formulation platform',
    'skip_to_content' => 'Skip to content',
    'nav' => [
        'label' => 'Page sections',
        'problem' => 'The problem',
        'features' => 'What it does',
        'plans' => 'Plans',
        'compare' => 'Comparison',
        'open_app' => 'Open the app',
    ],

    'hero' => [
        'eyebrow' => 'For factories in Egypt',
        'title' => 'Your formulas, their true cost, tiers and compliance, with numbers you can check',
        'subtitle' => 'Formula Lab is a platform for detergent, cosmetics, fragrance, air-care and moisturiser factories. Every number comes from a deterministic calculation engine, with its source and confidence level. The AI assistant never calculates: it only calls the engine.',
        'secondary' => 'See what it does',
        'points' => [
            'deterministic' => 'The same inputs always give the same result',
            'missing' => 'A missing value stops the calculation and is shown, never counted as zero',
            'sourced' => 'Every value has a source and a confidence level',
        ],
    ],

    'contact' => [
        'cta' => 'Request a trial',
        'cta_aria_whatsapp' => 'Request a trial on WhatsApp',
        'cta_aria_email' => 'Request a trial by e-mail',
        'unset_title' => 'The contact channel is not set yet',
        'unset_body' => 'No WhatsApp number or contact e-mail has been set for this page yet, so the trial button stays disabled until the product owner sets one.',
        'subject' => 'Formula Lab trial request',
        'prefill' => 'Hello, I would like to try Formula Lab. Factory name and product types: ',
    ],

    'problem' => [
        'title' => 'The problem we solve',
        'subtitle' => 'A factory formula is calculated in several places, and the numbers get lost between files.',
        'items' => [
            'spreadsheets' => [
                'title' => 'Scattered sheets and numbers without a source',
                'body' => 'The cost per kilo is in one file, the percentages in another, and nobody knows where a figure came from or how it was calculated.',
            ],
            'landed' => [
                'title' => 'Imported materials with an unclear cost',
                'body' => 'The invoice price is not the real cost: freight, duty, clearance and the exchange rate at purchase time all change the price per kilo.',
            ],
            'compliance' => [
                'title' => 'Limits and lists spread across documents',
                'body' => 'Regulatory limits for substances sit in separate documents, and checking them by hand on every formula takes time and lets mistakes through.',
            ],
            'ai_numbers' => [
                'title' => 'AI that answers with numbers nobody can check',
                'body' => 'An assistant that writes a number from its own head can be wrong without anyone noticing. In formulation, a wrong number is a wrong batch.',
            ],
        ],
    ],

    'features' => [
        'title' => 'What the platform does',
        'subtitle' => 'Everything listed here exists in the current product and is covered by tests. What is not built yet is marked "Coming soon".',
        'status' => ['available' => 'Available', 'coming_soon' => 'Coming soon'],
        'items' => [
            'engine' => [
                'title' => 'A deterministic calculation engine',
                'body' => 'All calculations use exact decimal numbers, never floating point. When a value is missing, the calculation stops and tells you what is missing instead of putting in a zero.',
            ],
            'costing' => [
                'title' => 'Full cost of the material and the product',
                'body' => 'Delivered materials with their freight and charges, a dated exchange rate and input tax with an effective date, and a price ladder from cost to shelf.',
            ],
            'tiers' => [
                'title' => 'Tiers with an optimizer',
                'body' => 'Economy, mid and premium. A linear-programming optimizer looks for the lowest cost within the formula constraints, and says why when there is no solution.',
            ],
            'compliance' => [
                'title' => 'Compliance and documents',
                'body' => 'Checks a formula against IFRA limits. IFRA and CosIng data are imported with their source and version, plus certificates of analysis (COA) and the authority file checklist. CosIng coverage is still partial and says so on screen. There is no Egyptian standards (ES) dataset yet.',
            ],
            'lab' => [
                'title' => 'The lab loop',
                'body' => 'Record lab trials for each formula version, with the measurements taken on them.',
            ],
            'production' => [
                'title' => 'Weighing sheet and batch tracing',
                'body' => 'An approved production order and a weighing sheet, batch tracing linked to the formula, and actual cost compared with calculated cost. Stock issue is carried out in Sanad.',
            ],
            'assistant' => [
                'title' => 'A formulation assistant with a number guard',
                'body' => 'An assistant that calls the engine and explains. Every number in its reply must come from an engine tool. It does not calculate by itself.',
            ],
            'calculators' => [
                'title' => 'Ready-made calculators',
                'body' => 'Saponification, sulfonic neutralization, dilution and active matter, HLB, litre and kilo, percent of weight, and fragrance and air-care. All on the same engine.',
            ],
            'sanad' => [
                'title' => 'Linked to Sanad',
                'body' => 'Stock, sales and suppliers live in Sanad, and the formulation platform sends it the product, the calculated unit cost and a suggested price. No parallel stock.',
            ],
            'offline' => [
                'title' => 'Offline desktop and Android apps',
                'body' => 'Not built yet. The current version runs in the browser against a server. We will announce them when they are ready.',
            ],
        ],
    ],

    'plans' => [
        'title' => 'Plans',
        'subtitle' => 'Start free with the calculators, and move up when you need formulas or production.',
        'period_label' => 'Billing period',
        'monthly' => 'Monthly',
        'annual' => 'Annual',
        'free' => 'Free',
        'recommended' => 'Where formulas start',
        'saving' => 'Saves {amount} ({percent}%) against 12 monthly payments',
        'trial' => '{days}-day trial',
        'no_trial' => 'No trial needed',
        'feature_soon' => 'Coming soon',
        'cta' => 'Request a trial',
        'vat_note' => 'Prices are in {currency}, excluding VAT. How VAT is treated has not been decided yet.',
        'first_year_lock' => 'Introductory price: a customer keeps the price they signed up at for their whole first year.',
        'price_proposal' => 'Current prices are a proposal delegated by the product owner and under review, not the result of a market study.',
        'offline_lifetime' => 'Offline lifetime licence for one device: not on sale yet, it needs the desktop build.',
    ],

    'compare' => [
        'title' => 'Us versus common alternatives',
        'subtitle' => 'A comparison of points you can check. We also list what others have and we do not.',
        'columns' => ['criterion' => 'Point', 'ours' => 'Formula Lab', 'theirs' => 'Common alternatives'],
        'states' => [
            'yes' => 'Available',
            'no' => 'Not available',
            'soon' => 'Coming soon',
            'not_listed' => 'Not listed on their public pages',
        ],
        'price' => [
            'ours_monthly' => '"{plan}" plan, monthly',
            'theirs_monthly' => 'Advertised monthly price',
            'ours_annual' => '"{plan}" plan, yearly',
            'theirs_annual' => 'Yearly subscription after the advertised discount',
            'below' => '{difference} lower ({percent}%)',
            'above' => '{difference} higher ({percent}%)',
            'same' => 'Same price',
        ],
        'rows' => [
            'price_monthly' => [
                'label' => 'Monthly price',
                'note' => 'The other side\'s figure is advertised in a public API and not shown as a plan in their app, so it is not confirmed that it is on sale.',
            ],
            'price_annual' => [
                'label' => 'Yearly price',
                'note' => 'Their list price before the discount is higher than this figure.',
            ],
            'trial' => [
                'label' => 'Free trial',
                'ours' => '{days} days, ending by itself on a date inside a signed licence. The owner issues the licence by hand for now, and there is no self-service activation in the app.',
                'theirs' => 'One week, requested from inside the app and activated by hand by their admin.',
            ],
            'licence' => [
                'label' => 'Licence model',
                'ours' => 'Monthly or annual subscription. The offline lifetime licence is not on sale yet.',
                'theirs' => 'A one-time permanent licence for one device (offline), or a cloud annual subscription.',
            ],
            'optimizer' => [
                'label' => 'Linear-programming tier optimizer',
                'ours' => 'Finds the lowest cost for each tier within the formula constraints, and explains why a case is infeasible.',
                'theirs' => 'Not listed in their plan descriptions or on their public page.',
            ],
            'landed' => [
                'label' => 'Delivered material cost',
                'ours' => 'Freight, duty, clearance and financing, with a dated exchange rate and input tax with an effective date.',
                'theirs' => 'Not listed in their plan descriptions or on their public page.',
            ],
            'compliance' => [
                'label' => 'Compliance on reference data',
                'ours' => 'IFRA limits, IFRA and CosIng data with their source, COA certificates and the authority file checklist. Coverage is partial.',
                'theirs' => 'Not listed in their plan descriptions or on their public page.',
            ],
            'assistant' => [
                'label' => 'Formulation assistant with a number guard',
                'ours' => 'Every number in the assistant\'s reply must come from an engine tool.',
                'theirs' => 'Not listed in their plan descriptions or on their public page.',
            ],
            'inventory' => [
                'label' => 'Stock inside the app',
                'ours' => 'Not inside Formula Lab: stock and sales are in Sanad through the link.',
                'theirs' => 'Listed among the plan features.',
            ],
            'library' => [
                'label' => 'Public formula library for subscribers',
                'ours' => 'We have no public library. We have sourced starting points, which are not a library of subscribers\' formulas.',
                'theirs' => 'Available to subscribers on the cloud plan.',
            ],
            'sync' => [
                'label' => 'Sync between devices',
                'ours' => 'Not built as a feature yet.',
                'theirs' => 'Manual sync of company data on the cloud plan.',
            ],
            'apps' => [
                'label' => 'Desktop and Android apps',
                'ours' => 'Not built yet. The current version runs in the browser.',
                'theirs' => 'Download links for Windows, macOS and Android on their public page.',
            ],
            'ads' => [
                'label' => 'Advertising',
                'ours' => 'No ads and no paid supplier directory.',
                'theirs' => 'Their public page has an advertising section for suppliers and manufacturers.',
            ],
        ],
        'footnote' => 'The comparison is based on public information available as of {date}, read from public pages without logging in. Figures and features may change on the other side.',
        'footnote_not_listed' => '"Not listed" means we did not see it on their public pages, not that they do not have it.',
        'footnote_correct' => 'If you find something inaccurate, tell us and we will correct it.',
    ],

    'closing' => [
        'title' => 'Try it on a formula from your factory',
        'body' => 'Tell us what you make and we will show you the cost per kilo and the tiers on a real formula.',
    ],

    'footer' => [
        'terms' => 'Terms of use',
        'open_app' => 'Open the app',
        'note' => 'Figures and comparisons on this page are read from the product settings when the page is shown.',
    ],
];
