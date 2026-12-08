<?php

use App\Enums\Landed\PriceBasis;

/*
| Costing (F-13): which price basis the cost report, the tier optimizer (/tiers/solve and the tiers page selector) and the assistant's
| calculate_formula cost materials with when the person has not chosen one. ONE setting, read through PriceBasis::configured().
|
|   quote      the stored price quotes (the default)
|   delivered  the delivered unit cost of the complete shipments that carry the material (G-07)
|   purchases  the actual weighted-average purchase price from Sanad (G-06)
|
| A value outside that list is refused with a translated message, never replaced by a fallback. The approval and the publishing of a cost are
| ALWAYS on the stored quotes, whatever this says. This is an operational preference, not a commercial or regulatory figure.
*/
return [
    /*
    | OWNER DECISION 2026-12-07 (orchestration/OWNER-DECISIONS.md item 14): the default basis stays `quote` until the delivered-cost coverage of the
    | materials used in the approved formulas EXCEEDS this percentage (a decimal string, strictly greater), then `delivered`. The coverage screen
    | reports whether it does (delivered-coverage `thresholdExceeded`); the switch itself is still made by a person through COSTING_DEFAULT_PRICE_BASIS
    | (an automatic switch would change every cost silently).
    */
    'delivered_switch_coverage_percent' => env('COSTING_DELIVERED_SWITCH_COVERAGE_PERCENT', '80'),

    'default_price_basis' => env('COSTING_DEFAULT_PRICE_BASIS', PriceBasis::Quote->value),
];
