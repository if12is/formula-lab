<?php

/* U-01: the sign-in screen, the roles and the areas of the app, and the server commands for accounts. */
return [
    'signed_out' => 'You are signed out.',
    'login' => [
        'page_title' => 'Sign in',
        'title' => 'Welcome back',
        'description' => 'Sign in to {app} with your e-mail address and password.',
        'email' => 'E-mail address',
        'email_placeholder' => 'name@company.com',
        'password' => 'Password',
        'remember' => 'Keep me signed in on this device',
        'submit' => 'Sign in',
        'forgot_title' => 'Forgot your password?',
        'forgot_hint' => 'Ask the owner of your account to set a new one. Resetting by e-mail is not available yet.',
        'aside_eyebrow' => 'Formulas, cost and compliance',
        'aside_statement' => 'One calm place for the formula, what it costs and whether it passes.',
        'aside_note' => 'Every figure is computed by the engine, never guessed.',
    ],
    'menu' => [
        'account' => 'Account',
        'sign_out' => 'Sign out',
        'signed_in_as' => 'Signed in as {name}',
    ],
    'roles' => [
        'owner' => 'Everything: formulas, costs, prices, production, accounts and settings.',
        'chemist' => 'Formulas, the lab, compliance and costs. No accounts or system settings.',
        'production' => 'Weights only: production orders, weighing and batches, with no percentages, prices or costs.',
        'accountant' => 'Costs only. No formula percentages and no sell prices.',
    ],
    'areas' => [
        'formulas' => 'formulas and materials',
        'lab' => 'the lab and compliance',
        'costs' => 'costs and prices',
        'production' => 'production',
        'quality' => 'data quality and measurements',
        'assistant' => 'the formulation assistant',
        'exports' => 'the export log',
        'system' => 'system settings',
        'users' => 'accounts',
    ],
    'command' => [
        'ask_name' => 'Full name',
        'ask_email' => 'E-mail address (the sign-in name)',
        'ask_password' => 'Password',
        'ask_password_again' => 'Password again',
        'password_mismatch' => 'The two passwords are not the same.',
        'owner_created' => 'The owner account :email was created. Sign in at /login.',
        'user_not_found' => 'No account has that e-mail address.',
        'password_set' => 'A new password was set for :email.',
    ],
];
