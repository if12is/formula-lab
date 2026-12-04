<?php

/*
| SP-1: sourced starting points. The data file is shipped with the engine (packages/engine/data/starting-points), validated by the
| engine itself and loaded by StartingPointSeeder. The file is the source of truth: every number in it was read from a source that
| was opened, and carries that source, where in it, its own words, and an L1-L6 confidence. A role the sources do not cover has no
| row ("no sourced range yet"); nothing in PHP fills it in.
*/
return [
    'data_path' => base_path('../../packages/engine/data/starting-points/starting-points.json'),

    /* The register the export command writes (plan/): one table per source, every number with its quote and locator. */
    'register_path' => base_path('../../plan/00-research/09-starting-points-register.md'),

    /* The source kind (App\Enums\SourceKind) stored for each confidence level of the data file's sources. */
    'source_kinds' => [
        'L1_coa_batch' => 'coa',
        'L2_supplier_tds' => 'supplier_tds',
        'L3_standard' => 'standard',
        'L4_regulatory_db' => 'regulatory_db',
        'L5_reference' => 'reference',
        'L6_community' => 'community',
    ],

    /*
    | SP-2: ranges built from the E-06 usage ranges (EPA CPDat). The picks file only says which substance of which CPDat product category stands for
    | which role of a family; every number comes from the usage_ranges table. A pick with fewer records than `min_records` is left out (a data-quality
    | rule of the owner's to confirm, see HUMAN-TODO SP-2), and a bound of 0 or 100 % is read as "no informative bound" (it comes from "<x" and ">y" declarations).
    */
    'cpdat' => [
        'picks_path' => base_path('../../packages/engine/data/starting-points/cpdat-picks.json'),
        'source_id' => 'cpdat-chemexpo',
        'min_records' => 15,
    ],

    /* Roles of the formula editor's hint panel and of the assistant tool answer are capped so a page or a model never gets a wall of rows. */
    'assistant_row_limit' => 40,
];
