<?php

/*
| N-03 / M-05 / N-10: how the imported CosIng and IFRA tables are read as compliance rules (the engine does it: packages/engine
| src/compliance/reference-rules.ts). Nothing here is a limit: limits only ever come from the imported rows. These are the decisions
| the rows themselves do not settle, each one listed in orchestration/HUMAN-TODO.md.
*/
return [
    /*
    | What the "%" of a CosIng annex limit means. The export does not say (the plain cell is just "0.5 %"), so it is UNDECIDED (null)
    | and no CosIng limit is compared: the check says "cannot evaluate: basis unknown". When the owner decides, set COMPLIANCE_COSING_PERCENT_BASIS=w/w
    | (the only basis the engine knows); Annex II prohibitions need no basis and always run.
    | Searched in the official sources that could be opened on 2026-12-04 (Regulation (EC) No 1223/2009 text on legislation.gov.uk, the CosIng page
    | of the Commission): none states the basis of the plain column, so it stays null. What was read and what could not be opened (eur-lex,
    | docsroom): docs/cosing-percent-basis.md.
    */
    'cosing_percent_basis' => env('COMPLIANCE_COSING_PERCENT_BASIS') ?: null,

    /* Cited with every CosIng limit that is compared, so the verdict says whose decision the basis is. */
    'cosing_percent_basis_reference' => env('COMPLIANCE_COSING_PERCENT_BASIS_REFERENCE', 'Owner decision (orchestration/HUMAN-TODO.md, N-03)'),

    /*
    | What the "%" of an IFRA standard limit means: the IFRA guidance for the 51st Amendment (imported as the categories source) says it itself,
    | section 1.3: "Unless otherwise specified, concentrations are expressed in weight-per-weight percent."
    */
    'ifra_percent_basis' => 'w/w',
    'ifra_percent_basis_reference' => 'IFRA Guidance for the use of IFRA Standards, 51st Amendment, section 1.3: "Unless otherwise specified, concentrations are expressed in weight-per-weight percent."',

    /*
    | CosIng is the list for cosmetic products. The product families (packages/engine/data/product-families.json) whose group is listed here are
    | screened against it; a detergent or an air freshener is not. A scope decision for the owner (HUMAN-TODO), not a number.
    */
    'cosing_family_groups' => ['skincare', 'personal_care'],

    /* Most CAS numbers one lookup may ask about (a formula has a few dozen). */
    'max_cas_per_request' => 500,

    /* Seconds the coverage summary is kept (it is rebuilt when an import or a setting changes the cache key anyway). */
    'coverage_cache_seconds' => 3600,

    /* Rows of each reason shown as examples on the coverage page. */
    'coverage_samples' => 5,
];
