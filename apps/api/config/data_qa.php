<?php

/*
| The data cleaning assistant (P-06). The checks are the engine's (packages/engine/src/data-qa): they compare what is already stored and
| sourced, and report. Nothing here is a chemical or regulatory limit: a range that is not stored is "range unknown", never a violation.
*/
return [
    /*
    | Percent within which a stored reference price and a purchase price per kg count as a power of ten apart (x1000 or /1000: a g/kg or
    | ton/kg slip). It is a detection sensitivity the owner decides (orchestration/HUMAN-TODO.md, P-06): EMPTY until then, and the check
    | is skipped (the screen says so) rather than run on a guessed value.
    */
    'unit_slip_tolerance_pct' => env('DATA_QA_UNIT_SLIP_TOLERANCE_PCT') ?: null,

    'list_per_page' => 25,

    'max_reason_length' => 1000,
];
