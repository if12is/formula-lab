<?php

/*
| U-05 / U-10: encrypted PostgreSQL backups, their SHA-256 manifest and the trial restore. See orchestration/context/backup-runbook.md.
| Every value here is an operating choice of the owner, not a regulatory number (see HUMAN-TODO U-05/U-10).
*/
return [
    /* Directory on the local disk that holds the encrypted backups and their manifests. S3 or another disk is a later, separate step. */
    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    /* 32 random bytes, base64 encoded (a "base64:" prefix is accepted). Never committed; absent => backups refuse to run. */
    'encryption_key' => env('BACKUP_ENCRYPTION_KEY'),

    /*
    | Retention policy, OWNER DECISION 2026-12-07 (orchestration/OWNER-DECISIONS.md item 10): `backup:run` keeps the newest backup of each of the last
    | 14 days, of each of the last 8 weeks and of each of the last 12 months (UTC; the current day/week/month counts) and prunes the rest. The newest
    | backup is never pruned. A tier set to 0 is off; all three 0 keeps every backup.
    */
    'retention' => [
        'daily' => (int) env('BACKUP_RETENTION_DAILY', 14),
        'weekly' => (int) env('BACKUP_RETENTION_WEEKLY', 8),
        'monthly' => (int) env('BACKUP_RETENTION_MONTHLY', 12),
    ],

    /*
    | Off-site copy (OWNER-DECISIONS item 10: S3-compatible). After each `backup:run` the encrypted file and its manifest are copied to this disk (config/filesystems.php,
    | `backup_offsite`, read from BACKUP_S3_*), checked by size and SHA-256, and the same 14/8/12 retention is applied there. It is OFF until BACKUP_OFFSITE_ENABLED=true:
    | it needs the owner's bucket and keys (HUMAN-TODO CL-2) and the league/flysystem-aws-s3-v3 package, which the owner has not yet approved adding. The code only uses the
    | filesystem contract, so it is tested against a fake disk. The bucket only ever holds ciphertext; the key never leaves the server and the owner's password manager.
    */
    'offsite' => [
        'enabled' => (bool) env('BACKUP_OFFSITE_ENABLED', false),
        'disk' => env('BACKUP_OFFSITE_DISK', 'backup_offsite'),
        'prefix' => env('BACKUP_OFFSITE_PREFIX', 'fl-backups'),
    ],

    /* Tables whose row counts are written into each manifest and compared after a restore. A name that does not exist is skipped. */
    'key_tables' => [
        'formulas',
        'formula_versions',
        'formula_lines',
        'trade_materials',
        'prices',
        'calc_runs',
        'lab_measurements',
        'production_orders',
        'production_batches',
        'audit_log',
        'users',
    ],

    /* Restore tests and `backup:restore` write only into a database that does not exist yet; this prefix names the monthly throwaway one. */
    'scratch_prefix' => env('BACKUP_SCRATCH_PREFIX', 'fl_restore_test_'),

    /* Database the tool connects to for CREATE/DROP DATABASE. */
    'maintenance_database' => env('BACKUP_MAINTENANCE_DATABASE', 'postgres'),

    'pg_dump_binary' => env('BACKUP_PG_DUMP_BINARY', 'pg_dump'),
    'pg_restore_binary' => env('BACKUP_PG_RESTORE_BINARY', 'pg_restore'),

    /* Seconds a pg_dump / pg_restore process may run before it is stopped. */
    'process_timeout_seconds' => (int) env('BACKUP_PROCESS_TIMEOUT', 3600),

    'schedule' => [
        'daily_at' => env('BACKUP_DAILY_AT', '02:00'),
        'restore_test_day' => (int) env('BACKUP_RESTORE_TEST_DAY', 1),
        'restore_test_at' => env('BACKUP_RESTORE_TEST_AT', '04:00'),
    ],
];
