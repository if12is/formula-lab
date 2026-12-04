<?php

/*
| The offline desktop app (S-09, D-08). The SQLite mirror is described by ONE file shared with the Electron app: the mirrored subset
| of this database (tables, columns, types, nullability, and every column left out with its reason). A test fails when this
| database drifts from it. See plan/02-specs/desktop-offline.md.
*/
return [
    /* The single schema definition of the mirror (apps/desktop/db/mirror-schema.json). */
    'mirror_schema_path' => env('DESKTOP_MIRROR_SCHEMA_PATH', base_path('../desktop/db/mirror-schema.json')),

    /* The plan keys the desktop app knows offline (apps/desktop/db/plans.json); a test compares them with config/plans.php. */
    'plans_path' => env('DESKTOP_PLANS_PATH', base_path('../desktop/db/plans.json')),

    /* The snapshot file format version written by `desktop:export`. */
    'snapshot_version' => 1,
];
