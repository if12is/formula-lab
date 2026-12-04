<?php

return [
    'nothing_pending' => 'No pending migrations: nothing blocks the deploy.',
    'pending' => 'Pending migrations: :count',
    'fresh_install' => 'Fresh database (nothing migrated yet): the destructive-operation scan is skipped because there is no data to lose.',
    'approved' => 'Migration :migration has a destructive operation (:operations) and carries an approval marker, reason: :reason. A fresh backup is required before it runs.',
    'blocked' => 'Migration :migration has a destructive operation (:operations) without an approval marker. Add a comment line to the file: // :marker <reason>, or split the change into two releases (add, then remove).',
    'marker_without_reason' => 'Migration :migration carries the :marker marker without a reason after it. Write the reason on the same line (operations: :operations).',
    'backup_none' => 'No successful backup is recorded. Run backup:run before deploying.',
    'backup_stale' => 'The newest successful backup is :minutes min old and the limit before a deploy is :max h. Run backup:run again.',
    'refused' => 'Deploy refused. No migration was run.',
    'passed' => 'Preflight passed: the migrations may run.',
    'operations' => [
        'drop_column' => 'drop column',
        'drop_table' => 'drop table',
        'drop_index_or_constraint' => 'drop index or constraint',
        'rename' => 'rename',
        'change_column' => 'change an existing column',
        'raw_destructive_sql' => 'destructive raw SQL',
    ],
];
