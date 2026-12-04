<?php

return [
    'command' => [
        'out_required' => '--out is required and must name a file that does not exist (the command never overwrites a file).',
        'exported' => 'Snapshot written to :path (:rows rows, id :snapshot). The file holds the formulas in plain text: keep it like a formula.',
    ],

    'errors' => [
        'schema_unreadable' => 'The offline mirror schema file is unreadable: :path.',
        'unknown_tenant' => 'There is no tenant with id :tenant.',
        'out_exists' => 'The file :path exists (the command never overwrites a file).',
        'tenant_missing' => '--tenant with the tenant id is required.',
    ],
];
