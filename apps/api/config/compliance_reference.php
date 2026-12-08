<?php

/*
| N-03 / M-05 / N-10: how the imported CosIng and IFRA tables are read as compliance rules (the engine does it: packages/engine
| src/compliance/reference-rules.ts). Nothing here is a limit: limits only ever come from the imported rows. These are the decisions
| the rows themselves do not settle, each one listed in orchestration/HUMAN-TODO.md.
*/
return [
    /*
    | What the "%" of a CosIng annex limit means. The export does not say (the plain cell is just "0.5 %") and no official source that could
    | be opened states it (docs/cosing-percent-basis.md, searched 2026-12-04). It is therefore an OWNER DECISION, taken 2026-12-07
    | (orchestration/OWNER-DECISIONS.md item 5): w/w. The 61 plain Annex III / V / VI limits are compared on it. It is NOT verified against a
    | source text, so every verdict that relies on it says so (origin owner_decision, verified false) and the confidence of those rows stays L4.
    | Set COMPLIANCE_COSING_PERCENT_BASIS to an empty value to switch the comparison off again (the check then says "basis unknown").
    | The only basis the engine knows is w/w; Annex II prohibitions need no basis and always run.
    */
    'cosing_percent_basis' => env('COMPLIANCE_COSING_PERCENT_BASIS', 'w/w') ?: null,

    /* Cited with every CosIng limit that is compared, so the verdict says whose decision the basis is. */
    'cosing_percent_basis_reference' => env('COMPLIANCE_COSING_PERCENT_BASIS_REFERENCE', 'Owner decision 2026-12-07 (orchestration/OWNER-DECISIONS.md item 5), not verified against a source text'),

    /*
    | Provenance of the CosIng basis, copied into the report data of every verdict that uses it (ReferenceProvenance.basisOrigin / basisDecidedAt /
    | basisDecidedBy / basisVerified). `verified` becomes true only when someone quotes the official sentence (docs/cosing-percent-basis.md).
    */
    'cosing_percent_basis_origin' => 'owner_decision',
    'cosing_percent_basis_decided_at' => '2026-12-07',
    'cosing_percent_basis_decided_by' => 'owner',
    'cosing_percent_basis_verified' => false,

    /*
    | What the "%" of an IFRA standard limit means: the IFRA guidance for the 51st Amendment (imported as the categories source) says it itself,
    | section 1.3: "Unless otherwise specified, concentrations are expressed in weight-per-weight percent."
    */
    'ifra_percent_basis' => 'w/w',
    'ifra_percent_basis_reference' => 'IFRA Guidance for the use of IFRA Standards, 51st Amendment, section 1.3: "Unless otherwise specified, concentrations are expressed in weight-per-weight percent."',
    'ifra_percent_basis_origin' => 'source_text',
    'ifra_percent_basis_verified' => true,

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
