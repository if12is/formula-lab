<?php

return [
    'title' => 'System health',
    'description' => 'Database, queue, storage, the last backup and the last Sanad sync. Read-only; it never shows a formula composition or a cost.',
    'refresh' => 'Re-run checks',
    'checks_title' => 'Checks',
    'overall' => [
        'title' => 'Overall status',
        'ready' => 'The system is ready for traffic',
        'not_ready' => 'The system is not ready: a critical check is failing',
        'degraded' => 'The system is running, with warnings that need follow-up',
        'checked_at' => 'Checked at',
    ],
    'columns' => [
        'check' => 'Check',
        'status' => 'Status',
        'detail' => 'Detail',
        'critical' => 'Critical',
    ],
    'critical_yes' => 'Critical (blocks readiness)',
    'critical_no' => 'Warning only',
    'self_check' => [
        'title' => 'Scheduled self-check',
        'description' => 'A scheduled command runs the same checks every {minutes} minutes and writes the result to the structured log.',
        'last' => 'Last result',
        'never' => 'The self-check has not run yet. Make sure the scheduler (etl-cron) is running.',
    ],
    'probes' => [
        'title' => 'External probe URLs',
        'description' => 'For any external monitoring tool. Both are outside the login and show statuses only, no detail.',
        'copy' => 'Copy link',
        'live' => 'Liveness (the process answers)',
        'ready' => 'Readiness (200 healthy, 503 a critical check is failing)',
    ],
    'database' => [
        'ok' => 'The database answers (:ms ms).',
        'failing' => 'Could not connect to the database.',
    ],
    'queue' => [
        'ok' => 'Queue connection (:connection) is healthy, :pending waiting.',
        'failing' => 'Could not read the queue (:connection).',
        'failed_jobs' => ':count job(s) failed for good on the queue (:connection).',
        'inline' => 'The queue runs in :connection mode (inline): there is no queue to watch.',
    ],
    'storage' => [
        'ok' => 'Storage can be written and read.',
        'ok_free' => 'Storage can be written and read, :free MB free.',
        'failing' => 'Could not write or read the storage directory.',
        'low_space' => ':free MB free, below the floor of :floor MB.',
    ],
    'backup' => [
        'ok' => 'The last successful backup is :hours h old.',
        'none' => 'No successful backup is recorded yet.',
        'stale' => 'The last successful backup is :hours h old; the limit is :max h.',
        'failed_since' => 'The last successful backup is :hours h old, and a backup attempt failed after it. Check the backup log.',
    ],
    'sanad_sync' => [
        'ok' => 'The last pull from Sanad was :minutes min ago.',
        'not_configured' => 'The Sanad link is not configured: the connection address or the access key is not set in the server settings.',
        'never' => 'The Sanad link is configured but nothing has been pulled yet.',
        'stale' => 'The last pull from Sanad was :minutes min ago; the limit is :max min.',
        'failed' => 'The last attempt to pull from Sanad failed.',
    ],
    'etl' => [
        'ok' => ':job: last successful run :hours h ago.',
        'never' => ':job has never run. Make sure the scheduler is running.',
        'only_skipped' => ':job only ever skipped: its source is not configured.',
        'failed_never_succeeded' => ':job has run but never succeeded. See the run history.',
        'stale' => ':job: the last successful run was :hours h ago; the limit is :max h.',
        'failed_since' => ':job: the last success was :hours h ago and a run failed after it. See the run history.',
    ],
    'command' => [
        'line' => ':check: :status. :detail',
        'overall' => 'Overall status: :status',
    ],
];
