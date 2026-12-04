<?php

use App\Enums\Confidence;

/*
| E-01 / E-07 / E-13: where the regulatory reference data is read from. These are the URLs that were opened and read on the retrieval
| date recorded with every imported row (nothing here is a value: values only ever come from the downloaded files).
| The confidence is the project's own scale (plan/00-research/02-interim-data-sources.md): CosIng and IFRA are "regulatory database" (L4).
*/
return [
    'confidence' => Confidence::L4RegulatoryDb->value,

    /** Where the raw downloaded files are kept (named by their SHA-256) so an import can be audited and repeated. */
    'storage_disk' => env('REFERENCE_DATA_DISK', 'local'),
    'storage_dir' => 'reference-data',

    /** How many rows of each kind (new, changed, removed) an import report lists by name; the counts are always complete. */
    'report_list_limit' => 200,

    /** Network limits of the downloader. */
    'http' => [
        'timeout_seconds' => 120,
        'retries' => 2,
        'retry_sleep_ms' => 500,
        'user_agent' => 'formula-lab-reference-import',
    ],

    'cosing' => [
        // {annex} is II, III, IV, V or VI.
        'export_url' => 'https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/{annex}/export-csv',
        'landing_url' => 'https://single-market-economy.ec.europa.eu/sectors/cosmetics/cosmetic-ingredient-database_en',
        'annexes' => ['II', 'III', 'IV', 'V', 'VI'],
        'publisher' => 'European Commission, DG GROW, CosIng database',
    ],

    'ifra' => [
        'amendment' => 51,
        'amendment_label' => '51st Amendment',
        'overview_url' => 'https://d3t14p1xronwr0.cloudfront.net/docs/Standards-Documentation/ifra-51st-amendment-ifra-standards-overview.xlsx',
        'guidance_url' => 'https://d3t14p1xronwr0.cloudfront.net/docs/Standards-Documentation/ifra-51st-amendment-guidance-for-the-use-of-ifra-standards.pdf',
        'documentation_page' => 'https://ifrafragrance.org/initiatives-positions/safe-use-fragrance-science/ifra-standards/ifra-standards-documentation',
        // {key} is IFRA_STD_001 and so on: the per-standard PDF, which prevails over the overview sheet.
        'standard_pdf_url' => 'https://d3t14p1xronwr0.cloudfront.net/docs/standards/{key}.pdf',
        'publisher' => 'IFRA (International Fragrance Association)',
        // The `pdftotext` binary (poppler) reads the guidance PDF for the category table; without it the categories are reported as a gap.
        'pdftotext_binary' => env('PDFTOTEXT_BINARY', 'pdftotext'),
    ],

    /*
    | Licence and attribution, as READ from the publishers' own pages on the retrieval date (E-12). Anything not read is `null`
    | and listed in orchestration/HUMAN-TODO.md; no licence is assumed from memory.
    */
    'licences' => [
        'cosing' => [
            'licence' => null,
            'statement' => 'CosIng page: "Please note that CosIng database has informative purpose and no legal value." and "CosIng is a non-legally binding information database ... Only Regulation (EC) No 1223/2009 and its Annexes establish whether, and under which conditions, substances may be used in cosmetic products."',
            'attribution' => 'Source: European Commission, CosIng database (Regulation (EC) No 1223/2009, Annexes II to VI).',
            'verified' => false,
        ],
        'ifra' => [
            'licence' => null,
            'statement' => 'ifrafragrance.org footer: "Copyright © 2026 IFRA". The overview sheet says: "The information included in the individual IFRA Standards prevail over the information from this Excel file. IFRA cannot guarantee the correctness of the content and therefore recommends to verify the information with the individual Standards in case of doubts."',
            'attribution' => 'Source: IFRA Standards, 51st Amendment (International Fragrance Association), Copyright IFRA.',
            'verified' => false,
        ],
    ],
];
