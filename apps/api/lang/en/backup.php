<?php

return [
    'command' => [
        'fetched' => 'Backup :file was fetched from the off-site disk into the local directory.',
        'offsite_copied' => 'Off-site copy: written and checked (size and SHA-256).',
        'offsite_pruned' => 'Old off-site copies removed: :count.',
        'created' => 'Backup :file written (:bytes bytes, encrypted).',
        'sha256' => 'SHA-256: :hash',
        'pruned' => 'Old backups pruned: :count.',
        'verified' => 'Backup :file verified: manifest signature, SHA-256 and decryption are all good.',
        'restored' => 'Backup :file restored into database :database.',
        'into_required' => 'Give the name of a new scratch database with --into=<name>.',
        'table' => 'Table',
        'expected' => 'Manifest',
        'actual' => 'Restored',
        'result' => 'Result',
        'match' => 'match',
        'differs' => 'differs',
    ],
];
