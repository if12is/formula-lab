<?php

/*
| The tiers screen (S-05). This file holds no limit, margin or price of its own: the profiles of the tiers are written by a person, with a
| source, on the screen (orchestration/HUMAN-TODO.md, J-02), or loaded from the sourced data file below.
*/
return [
    /* Most materials a profile may list as forbidden or bounded. */
    'max_listed_materials' => 100,

    /*
    | J-02: the shipped profiles of the 5 MVP products x 3 tiers (packages/engine/data/tiers). The file holds only figures read from an opened
    | source (everything else is null and listed in its `gaps`); it is `self_reviewed` (Claude, owner decision 2026-12-07), never signed.
    | Loading it never replaces a profile a person already saved.
    */
    'data_path' => base_path('../../packages/engine/data/tiers/tier-profiles.json'),
];
