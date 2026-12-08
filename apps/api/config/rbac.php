<?php

use App\Enums\Role;

/*
| U-01: who may open what. The four roles are the owner's (OWNER-DECISIONS item 1): owner (everything), chemist (formulas, lab, compliance; sees costs
| as config/field_visibility.php allows), production (weights only: no percentages, no prices, no costs) and accountant (costs only: no formula
| percentages, no sell prices). Two layers, both on the server:
|   1. `areas` (this file): a route group is open to a role or answers 403. `view` covers GET and HEAD, `manage` every other method. One middleware
|      (`area:<name>`, App\Http\Middleware\EnsureAreaAccess) applies it, and each ability is also a Gate (`formulas.view`, `costs.manage`...).
|   2. field visibility (config/field_visibility.php): inside a screen a role may open, the keys it may not receive are stripped from every payload.
| Nothing here is a chemical, regulatory or commercial number; the area split is a default the owner confirms (HUMAN-TODO U-01).
*/
return [
    'areas' => [
        // The formula library and everything it is made of: formulas, materials, families, templates, starting points, packaging, calculators, reference data.
        // The accountant reads (cost reports, material prices; the recipe is stripped by field visibility) and never writes.
        'formulas' => [
            'view' => [Role::Owner, Role::Chemist, Role::Accountant],
            'manage' => [Role::Owner, Role::Chemist],
        ],
        // The lab loop and compliance: trials, rule sets, EDA file, certificates of analysis, the tier optimizer, data cleaning.
        'lab' => [
            'view' => [Role::Owner, Role::Chemist],
            'manage' => [Role::Owner, Role::Chemist],
        ],
        // Costs and prices: cost approval and publishing to Sanad, landed cost, shipments, price lists, the price ladder, exchange rates.
        'costs' => [
            'view' => [Role::Owner, Role::Chemist, Role::Accountant],
            'manage' => [Role::Owner, Role::Accountant],
        ],
        // Production orders, the weighing sheet, batches, deviations, lot trace. The operator reads and records; approval is `production.approver_roles`.
        'production' => [
            'view' => [Role::Owner, Role::Chemist, Role::Production, Role::Accountant],
            'manage' => [Role::Owner, Role::Chemist, Role::Production],
        ],
        // Data quality and measurements (weights, durations, batches): every role reads them; the sensitive keys are stripped per role.
        'quality' => [
            'view' => [Role::Owner, Role::Chemist, Role::Production, Role::Accountant],
            'manage' => [Role::Owner, Role::Chemist, Role::Production],
        ],
        // The formulation assistant sends formula content to the model provider (P-10 consent): only the roles that may read recipes.
        'assistant' => [
            'view' => [Role::Owner, Role::Chemist],
            'manage' => [Role::Owner, Role::Chemist],
        ],
        // The export log is the owner's; printing a document (a POST that logs it) is open to the roles that can read documents.
        'exports' => [
            'view' => [Role::Owner],
            'manage' => [Role::Owner, Role::Chemist, Role::Production, Role::Accountant],
        ],
        // The operator screens: system health, the licence, the desktop sync conflicts.
        'system' => [
            'view' => [Role::Owner],
            'manage' => [Role::Owner],
        ],
        // Accounts: create, change role, disable.
        'users' => [
            'view' => [Role::Owner],
            'manage' => [Role::Owner],
        ],
    ],

    /* Sign-in protection (operating choices, not regulatory values). Laravel's own default is five tries a minute per address and IP. */
    'login' => [
        'max_attempts' => (int) env('AUTH_LOGIN_MAX_ATTEMPTS', 5),
        'decay_seconds' => (int) env('AUTH_LOGIN_DECAY_SECONDS', 60),
        /* A second counter per IP alone, so rotating the e-mail address does not reset the budget. */
        'max_attempts_per_ip' => (int) env('AUTH_LOGIN_MAX_ATTEMPTS_PER_IP', 20),
    ],

    'password_min_length' => (int) env('AUTH_PASSWORD_MIN_LENGTH', 10),
];
