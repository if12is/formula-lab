<?php

/*
| Desktop sync, server side (V-07). The contract is plan/02-specs/desktop-offline.md (section "Sync contract"). Authentication is the signed
| licence the desktop already holds (U-09): no new auth system. U-01 (users and roles) is an owner blocker, so the API knows the DEVICE and the
| TENANT of a licence, not a person.
|
| Every number here that is not a fact about the data is an OPERATING ASSUMPTION of this task, not a measured or owner-approved figure
| (orchestration/HUMAN-TODO.md, V-07). Where there is no basis the value is null and the feature that needs it stays off.
*/
return [
    /* The licence feature a device needs to sync (config/plans.php). The synced data are formulas, prices and their materials. */
    'required_feature' => 'formulas',

    /* Largest batch one push may carry. OPERATING ASSUMPTION (a request-size guard, not a business rule). The desktop sends at most 100. */
    'max_batch_items' => 500,

    /* Changes one pull page returns before `has_more` is true. OPERATING ASSUMPTION (a response-size guard). */
    'pull_page_size' => 500,

    /*
    | Header names of the machine API. The licence travels as `Authorization: Licence <base64 of the .lic file>`; the device id as `X-Device-Id`
    | (the licence may be bound to it). HTTPS is the transport's job: the licence is a bearer secret.
    */
    'device_header' => 'X-Device-Id',

    /*
    | The status line written to the structured log by the scheduler (`sync:status --log`), in minutes. NULL = not scheduled: no interval has a basis
    | yet. The command works by hand either way.
    */
    'status_log_every_minutes' => env('SYNC_STATUS_LOG_EVERY_MINUTES') === null ? null : (int) env('SYNC_STATUS_LOG_EVERY_MINUTES'),

    /*
    | Days a change-feed pointer (sync_changes) is kept before `sync:prune` may delete it: OWNER DECISION 2026-12-07 (orchestration/OWNER-DECISIONS.md item 8).
    | 0 switches pruning off. Only pointers a newer pointer of the same record supersedes (and old conflict resolutions) are deleted, so a device that
    | comes back after the retention loses no change (device pull cursors are not tracked on the server).
    */
    'retention_days' => (int) env('SYNC_RETENTION_DAYS', 90),

    /* Rows per page of the conflicts screen when the request does not say. OPERATING ASSUMPTION (display only). */
    'list_per_page' => 25,

    /* Longest reason a person may write when deciding a conflict, in characters. OPERATING ASSUMPTION (storage guard). */
    'max_reason_length' => 2000,

    /*
    | The columns of a conflict's root record a person may change when merging by hand, per mirrored table. Identity, tenant, timestamps and the
    | version hash are never editable: the hash is computed from the lines, and a record keeps the id it was made with.
    */
    'mergeable_columns' => [
        'formulas' => ['code', 'name', 'product_type', 'tier'],
        'formula_versions' => ['reason'],
        'prices' => ['amount', 'currency', 'quoted_on', 'fx_rate', 'fx_source'],
    ],

    /*
    | Columns the conflicts screen hides from a role that is not sent the field group (config/field_visibility.php, U-07), per mirrored table.
    | A person who cannot see what the two sides say cannot decide between them, so deciding is refused to them too.
    */
    'hidden_columns' => [
        'cost' => ['prices' => ['amount', 'fx_rate', 'fx_source']],
        'percentage' => ['formula_lines' => ['percent_ww', 'addition_temp_c']],
    ],
];
