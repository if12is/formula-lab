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
    | E-03: the UK frame formulations (OPSS, Submit Cosmetic Product Notification service). The pages listed here are public (no sign-in). The
    | importer reads only the product categories named in `categories` (the ones our product families fall under); the others stay listed in the
    | index (coverage) and are not fetched. A category is the number before the dot in the formulation number (1 = Skin care, 2 = Skin cleansing,
    | 8 = Perfumes, 10 = Hair and scalp care, as the index page names them).
    */
    'frame_formulations' => [
        'base_url' => 'https://search.cosmetic-product-notifications.service.gov.uk',
        'index_path' => '/frame_formulations',
        'terms_url' => 'https://search.cosmetic-product-notifications.service.gov.uk/help/terms-and-conditions',
        'categories' => ['1', '2', '8', '10'],
        // Pause between page requests, so a read is polite to a public service.
        'delay_ms' => 300,
        'publisher' => 'UK Office for Product Safety and Standards (OPSS), Cosmetic Product Notification service',
    ],

    /*
    | E-09: Open Beauty Facts, the products sold in Egypt. One bulk dump file (JSON Lines, gzip) is downloaded, never the API product by product, so
    | their rate limits and terms on automated queries are not touched; the downloader identifies itself with the generic `http.user_agent` above and
    | sends nothing about the install. The dump is filtered to the products whose `countries_tags` list `country_tag`.
    */
    'obf' => [
        'dump_url' => 'https://static.openbeautyfacts.org/data/openbeautyfacts-products.jsonl.gz',
        'product_url' => 'https://world.openbeautyfacts.org/product/{code}',
        'country_tag' => 'en:egypt',
        'publisher' => 'Open Beauty Facts contributors',
    ],

    /*
    | E-04: PubChem PUG REST. Each base substance is looked up by CAS number (two requests: the properties, then the synonyms that confirm the CAS belongs
    | to the compound found), one request at a time with a pause between them. The usage policy read on 2026-12-08 asks for no more than 5 requests per
    | second; the default pause (300 ms) keeps below 4. The values are read from the answers, never typed in.
    */
    'pubchem' => [
        'base_url' => 'https://pubchem.ncbi.nlm.nih.gov/rest/pug',
        'compound_url' => 'https://pubchem.ncbi.nlm.nih.gov/compound/{cid}',
        'properties' => ['MolecularFormula', 'MolecularWeight', 'IUPACName', 'Title'],
        'delay_ms' => (int) env('PUBCHEM_DELAY_MS', 300),
        /* Wait after a 503 / 429 / dropped connection: this many ms times the attempt number (PubChem blocks a client that keeps pushing). */
        'retry_backoff_ms' => 2000,
        /* Extra pause when the throttling header says Yellow (50-75% of the limit) or Red (more than 75%). */
        'throttle_pause_ms' => ['Yellow' => 1000, 'Red' => 3000],
        /* Where the base substances are named: the substances table, the usage ranges, and these files of the engine data (every CAS number in them). */
        'base_substance_files' => [
            '../../packages/engine/data/starting-points/starting-points.json',
            '../../packages/engine/data/starting-points/cpdat-picks.json',
        ],
        /* A molecular weight we hold differs from PubChem's by more than the rounding of the shorter of the two (PubChem prints 2 decimals). */
        'mw_decimals' => 2,
    ],

    /*
    | E-08: the open oil database of soapformulator.com (ODbL), one JSON file read once per import (never page by page). The importer refuses a file whose
    | own `license` field no longer names ODbL. `fatty_acid_codes` is nomenclature, not data: the publisher's acid name -> the Codex template's `fa:` code (a
    | name with a chain-length ambiguity, such as the two linolenic acids, is left out and so is never compared). Only the acids named here are compared
    | with the Codex fatty-acid ranges; the oil key is the same lowercase-hyphen text on both sides.
    */
    'soap_oils' => [
        'data_url' => 'https://soapformulator.com/data/oils.json',
        'page_url' => 'https://soapformulator.com/oils',
        'record_url' => 'https://soapformulator.com/oils/{key}',
        'terms_url' => 'https://soapformulator.com/terms',
        'licence_marker' => 'odbl',
        'publisher' => 'soapformulator.com',
        'codex_publisher_marker' => 'codex alimentarius',
        'fatty_acid_codes' => [
            'caproic' => 'C6:0', 'caprylic' => 'C8:0', 'capric' => 'C10:0', 'lauric' => 'C12:0', 'myristic' => 'C14:0', 'palmitic' => 'C16:0',
            'palmitoleic' => 'C16:1', 'stearic' => 'C18:0', 'oleic' => 'C18:1', 'linoleic' => 'C18:2', 'linolenic' => 'C18:3', 'arachidic' => 'C20:0',
            'gadoleic' => 'C20:1', 'behenic' => 'C22:0', 'erucic' => 'C22:1', 'lignoceric' => 'C24:0',
        ],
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
            'source' => 'CosIng Annexes II to VI',
            'publisher' => 'European Commission, DG GROW',
            'url' => 'https://single-market-economy.ec.europa.eu/sectors/cosmetics/cosmetic-ingredient-database_en',
            'confidence' => Confidence::L4RegulatoryDb->value,
            'share_alike' => null,
            'ships_data' => false,
            'ships_note' => 'Kept in the install\'s own database (cosing_entries); not part of the engine data package and not in any export.',
        ],
        'ifra' => [
            'licence' => null,
            'statement' => 'ifrafragrance.org footer: "Copyright © 2026 IFRA". The overview sheet says: "The information included in the individual IFRA Standards prevail over the information from this Excel file. IFRA cannot guarantee the correctness of the content and therefore recommends to verify the information with the individual Standards in case of doubts."',
            'attribution' => 'Source: IFRA Standards, 51st Amendment (International Fragrance Association), Copyright IFRA.',
            'verified' => false,
            'source' => 'IFRA Standards 51st Amendment (overview sheet, guidance, per-standard PDFs)',
            'publisher' => 'IFRA (International Fragrance Association)',
            'url' => 'https://ifrafragrance.org/initiatives-positions/safe-use-fragrance-science/ifra-standards/ifra-standards-documentation',
            'confidence' => Confidence::L4RegulatoryDb->value,
            'share_alike' => null,
            // The IFRA category list and the product-family map (not the per-substance limits) are in packages/engine/data.
            'ships_data' => true,
            'ships_note' => 'The 18 category names and the product-type placement ship in packages/engine/data/ifra-categories.json; the per-substance limits stay in the install\'s database.',
        ],
        'codex' => [
            'licence' => 'FAO website terms: copying, printing and downloading for private study, research and teaching and for non-commercial products or services with acknowledgement of FAO (not an open licence)',
            'statement' => 'Read on 2026-12-08 from https://www.fao.org/contact-us/terms/en/ (Terms and Conditions, REUSE OF WEB CONTENT): "Content on the FAO website is protected by copyright." and "All other content on the FAO website (except where otherwise indicated), may be copied, printed and downloaded for private study, research and teaching purposes, and for use in non-commercial products or services, provided that appropriate acknowledgement of FAO as the source and copyright holder is given and that FAO\'s endorsement of users\' views, products or services is not stated or implied in any way." and "All requests for translation and adaptation rights, and for resale and other commercial use rights should be addressed to" the FAO licence address; also "Third-party content ... Examples of components can include, but are not limited to, tables, figures, or images." What was read as the standard: ALINORM 99/17 (Report of the 16th Session of the Codex Committee on Fats and Oils, March 1999, Acrobat PDF of 74 pages) at https://www.fao.org/4/X1736e/X1736e.pdf, whose Appendix II (Draft Standard for Named Vegetable Oils) and Appendix III (Draft Standard for Named Animal Fats) are the Step 8 drafts sent for adoption in 1999. This is NOT the current CXS 210/211 edition: www.codexalimentarius.org answered connection reset, codex.fao.org and openknowledge.fao.org answered 403 (proxy), workspace.fao.org demanded a Microsoft sign-in, so no later revision could be opened. The document itself carries no copyright or licence notice. The Codex-specific terms of use page was not read.',
            'attribution' => 'Source: Codex Alimentarius Commission (FAO/WHO), ALINORM 99/17, Appendix II (Draft Standard for Named Vegetable Oils) and Appendix III (Draft Standard for Named Animal Fats), Step 8 drafts of CODEX STAN 210-1999 and 211-1999. (c) FAO/WHO. FAO does not endorse this product.',
            'verified' => true,
            'source' => 'Codex Alimentarius ALINORM 99/17 Appendix II and III (CXS 210/211 drafts at Step 8), tables read by script and checked by eye on the rendered pages',
            'publisher' => 'Codex Alimentarius Commission (FAO/WHO)',
            'url' => 'https://www.fao.org/4/X1736e/X1736e.pdf',
            'confidence' => Confidence::L3Standard->value,
            'share_alike' => false,
            // Internal only (owner decision 16, 2026-12-07): personal / non-commercial use, data is not shipped.
            'ships_data' => false,
            'ships_note' => 'Kept in the install\'s own database (codex_oil_values) as a reference range, reviewed flag needs_review: not in the engine data package, not in any seed or export (owner decision 16: internal, non-commercial). FAO terms allow non-commercial use with acknowledgement; commercial use or redistribution needs FAO\'s permission (HUMAN-TODO E-02).',
        ],
        'did' => [
            'licence' => null,
            'statement' => 'Not read: environment.ec.europa.eu, ec.europa.eu/environment and eur-lex.europa.eu were not reachable on 2026-12-04 (proxy 403 / WAF challenge), so neither the DID list nor its terms of use could be opened.',
            'attribution' => 'Source: European Commission, EU Ecolabel, Detergents Ingredients Database (DID list) 2023, Part A.',
            'verified' => false,
            'source' => 'DID list 2023 Part A (typed in by hand)',
            'publisher' => 'European Commission, EU Ecolabel',
            'url' => 'https://environment.ec.europa.eu/topics/circular-economy-topics/eu-ecolabel/product-groups-and-criteria/cleaning_en',
            'confidence' => Confidence::L4RegulatoryDb->value,
            'share_alike' => null,
            'ships_data' => false,
            'ships_note' => 'No value is imported yet. Once imported the entries live in the install\'s database.',
        ],
        'frame_formulations' => [
            'licence' => null,
            'statement' => 'Terms and conditions of the Cosmetic product notifications service, section "Our material on the Service": "Most of our material on the Service is subject to Crown copyright protection and is published under the Open Government Licence (OGL). Some of our material is exempt from the OGL – please check the list of exemptions." and then "An exception to this is that you may not reproduce any of the data the Service contains without first obtaining our permission." Page footer: "© Crown copyright". The frame formulation pages are data of the Service, so the OGL is NOT confirmed for them: permission from OPSS is the open question.',
            'attribution' => 'Source: UK Office for Product Safety and Standards, Submit Cosmetic Product Notification service, frame formulations (Crown copyright).',
            'verified' => false,
            'source' => 'UK frame formulations (OPSS)',
            'publisher' => 'UK Office for Product Safety and Standards (OPSS)',
            'url' => 'https://search.cosmetic-product-notifications.service.gov.uk/frame_formulations',
            'confidence' => Confidence::L4RegulatoryDb->value,
            'share_alike' => null,
            'ships_data' => false,
            'ships_note' => 'Kept in the install\'s own database (frame_formulation_limits) only: not in the engine data package, not in any seed or export, and the raw pages are not committed. Permission from OPSS is needed before any redistribution (HUMAN-TODO E-03).',
        ],
        'pubchem' => [
            'licence' => null,
            'statement' => 'Read from the publisher on 2026-12-08 (pubchem.ncbi.nlm.nih.gov/docs, Markdown pages). Programmatic access: "We ask that any user, application, or organization not make more than 5 requests per second". Downloading: "PubChem is a free to use database with most of the data readily available for download. Exceptions may exist in cases where licensing agreements prevent our data contributors from allowing bulk downloads of some data sets." Licence: "The data in PubChem comes from hundreds of data contributors ... A data source may provide explicit data license information. One should check with the PubChem data source for the most current data licensing information." and, on data sources, "licensing and reuse conditions are defined by the source". NOT read: the NCBI Policies and Disclaimers page and the NLM Web Policies page that PubChem points to (www.ncbi.nlm.nih.gov and www.nlm.nih.gov are not open for this environment, 403), so the public-domain / US-government statement is not confirmed here and no licence is recorded.',
            'attribution' => 'Source: PubChem, National Library of Medicine / NCBI (pubchem.ncbi.nlm.nih.gov), compound record of the CID shown with each value.',
            'verified' => false,
            'source' => 'PubChem PUG REST (molecular formula, molecular weight, names by CAS number)',
            'publisher' => 'National Center for Biotechnology Information (NCBI), National Library of Medicine',
            'url' => 'https://pubchem.ncbi.nlm.nih.gov/docs/programmatic-access',
            // L4: a curated database record; for a mixture or polymer the structure it holds is a representative one (the lookup status and the quality report say when a CAS is not a single compound).
            'confidence' => Confidence::L4RegulatoryDb->value,
            'share_alike' => null,
            'ships_data' => false,
            'ships_note' => 'Kept in the install\'s own database (pubchem_compounds). Only a substance\'s empty molecular weight / formula is filled from it (recorded on the row); not in the engine data package and not in any export until the NCBI/NLM policy pages have been read (HUMAN-TODO E-04).',
        ],
        'open_beauty_facts' => [
            'licence' => 'ODbL 1.0 (database) and DbCL 1.0 (contents)',
            'statement' => 'Read from the publisher on 2026-12-08. world.openbeautyfacts.org/data: "The Open Beauty Facts database is available under the Open Database License (ODbL). The individual contents of the database are available under the Database Contents License (DbCL). Products images are available under the Creative Commons Attribution ShareAlike licence (CC-BY-SA)." Attribute: "You must attribute any public use of the database, or works produced from the database ... (e.g. \"Contains data from Open Beauty Facts, available under the Open Database License\")". Share-Alike: "If you publicly use any adapted version of this database, or works produced from an adapted database, you must also offer that adapted database under the ODbL and share your modifications back." Bulk use: "Use bulk exports for offline, analytical, or caching needs"; the JSONL export (openbeautyfacts-products.jsonl.gz) is the one this importer reads. Terms of use page (world.openbeautyfacts.org/terms-of-use): "Open Food Facts does not guarantee the accuracy of the information and data present on the site and in the database" and "The information and data is provided only for indicative information." Photos are never imported. Not read: the full ODbL/DbCL texts on opendatacommons.org (the host is not opened for this environment, 403), so the statement rests on the publisher\'s own summary.',
            'attribution' => 'Contains information from Open Beauty Facts (world.openbeautyfacts.org), made available under the Open Database Licence (ODbL); individual contents under the Database Contents Licence (DbCL).',
            'verified' => true,
            'source' => 'Open Beauty Facts product dump (countries = Egypt)',
            'publisher' => 'Open Beauty Facts contributors',
            'url' => 'https://world.openbeautyfacts.org',
            // L6: crowd-sourced and unaudited. A market-analysis dataset, never a compliance source.
            'confidence' => Confidence::L6Community->value,
            'share_alike' => true,
            // The data does not ship today (kept in the install's database only). Whether it may ever ship is the owner's decision (null = undecided).
            'ships_data' => false,
            'ships_decision' => null,
            'ships_note' => 'Kept in the install\'s own database (obf_products, obf_product_ingredients) as a separate market-analysis dataset: not in the engine data package, not in any seed or export, never joined to the material, usage or compliance data. Share-alike (ODbL) would apply to any database derived from it; whether it may ever ship is the owner\'s decision, still open (HUMAN-TODO E-09).',
        ],
        'soapformulator' => [
            'licence' => 'ODbL 1.0',
            'statement' => 'Read from the publisher on 2026-12-08 (soapformulator.com, plain pages and the data file). /oils: "Download the database as CSV or JSON, free to reuse under the ODbL." and "The dataset is open (ODbL) and built only from primary documents: Codex Alimentarius standards, pharmacopoeia monographs, peer-reviewed papers, USDA FoodData Central, PlantFAdb and producers\' own specification sheets. Nothing was copied from another calculator, a reseller or a forum. A value that could not be sourced cleanly is left blank and the gap is noted on the oil\'s page." /about: "The ingredient database is licensed ODbL and built only from primary documents. The formula library is MIT. If you run a blog, a supply shop or another tool, you may use both, with attribution." Footer: "Open ingredient database - ODbL". The data file /data/oils.json names its licence: "license":"https://opendatacommons.org/licenses/odbl/1-0/". /terms (last changed 2026-11-16) has no clause on the data, none against automated reading, and robots.txt allows every path (User-agent: * / Allow: /); the file is read once per import with the generic user agent. The records themselves say they are the publisher\'s reading of other documents (Codex, pharmacopoeias, papers, producers\' sheets); where a record\'s primary document is a Codex standard, the Codex comparison is a check of two readings of the same document. Not read: the ODbL text on opendatacommons.org (the host is not opened for this environment), so the statement rests on the publisher\'s own pages.',
            'attribution' => 'Contains information from the soapformulator.com open ingredient database (https://soapformulator.com/oils), made available under the Open Database Licence (ODbL) 1.0.',
            'verified' => true,
            'source' => 'soapformulator.com open oil database (saponification and iodine values, fatty acids)',
            'publisher' => 'soapformulator.com (Flexible web Solutions)',
            'url' => 'https://soapformulator.com/oils',
            // L6 by the owner\'s decision (plan task E-08): the publisher\'s own reading of primary documents, not audited by us. A reference to compare with the Codex ranges, never a limit.
            'confidence' => Confidence::L6Community->value,
            'share_alike' => true,
            // Internal only (owner decision 16, 2026-12-07): the data is not shipped. Whether a derived database may ever ship is the owner\'s decision (null = undecided).
            'ships_data' => false,
            'ships_decision' => null,
            'ships_note' => 'Kept in the install\'s own database (soap_oil_records) as a reference to compare with the Codex ranges: not in the engine data package, not in any seed or export, never used as a calculation input. Share-alike (ODbL) would apply to any database derived from it; whether it may ever ship is the owner\'s decision, still open (HUMAN-TODO E-08).',
        ],
    ],

    /*
    | E-12: which licence entry each imported dataset falls under. A test fails for any ReferenceDataset case missing here, so a new importer
    | cannot ship without its licence being written down (or its absence admitted as null).
    */
    'licence_sources' => [
        'cosing_annex_ii' => 'cosing',
        'cosing_annex_iii' => 'cosing',
        'cosing_annex_iv' => 'cosing',
        'cosing_annex_v' => 'cosing',
        'cosing_annex_vi' => 'cosing',
        'ifra_standards' => 'ifra',
        'ifra_categories' => 'ifra',
        'codex_oils' => 'codex',
        'did_list' => 'did',
        'frame_formulations' => 'frame_formulations',
        'obf_products' => 'open_beauty_facts',
        'pubchem_compounds' => 'pubchem',
        'soap_oils' => 'soapformulator',
    ],

    /*
    | Sources the plan names but that have no importer yet. Listed so the obligations are known before the first byte is imported (an entry has the same
    | fields as one of `licences`, plus `task`). Empty now: soapformulator.com (E-08) has its importer and its own entry above.
    */
    'planned_licences' => [],

    /*
    | V-03: when the scheduler runs the imports, and how old the newest successful run may be before the monitoring self-check warns.
    | Cadence and tolerance are operating choices (HUMAN-TODO V-03), not regulatory values. Weekly: day 0 = Sunday.
    */
    'schedule' => [
        'cosing' => ['frequency' => 'weekly', 'day' => 0, 'at' => '03:30', 'max_age_hours' => (int) env('ETL_COSING_MAX_AGE_HOURS', 192)],
        'prices' => ['frequency' => 'daily', 'at' => '04:10', 'max_age_hours' => (int) env('ETL_PRICES_MAX_AGE_HOURS', 36)],
        /* A lock left by a crashed run expires after this many minutes. */
        'lock_minutes' => 120,
    ],

    /* The quality report lists conflicts by name up to this many; the counts are always complete. */
    'quality' => [
        'conflict_list_limit' => 100,
    ],

    /*
    | X-02 / X-03: the watch (`reference:watch`) over the public pages where amendments and notices are announced. It fingerprints what a reader sees, keeps the
    | log of every look (reference_watch_checks) and flags a change for a person to read. It never imports or applies anything.
    |  - cosing_page, ifra_amendments: the two pages already read for the licence register (landing_url, documentation_page above); reachable and read on 2026-12-08.
    |  - wto_tbt_egypt, egypt_standards: NO address is configured. The WTO hosts (eping.wto.org, tbtims.wto.org) answered 403 from the build network, so no page was read,
    |    and the Egyptian Organization for Standardization page that lists new standards was never opened. Set WATCH_WTO_TBT_EGYPT_URL / WATCH_EGYPT_STANDARDS_URL to
    |    the page that lists Egypt's notifications / new standards (see orchestration/HUMAN-TODO.md); until then each look is recorded as "not configured", never guessed.
    | `confidence` is the scale of the project (L4 = regulatory database / publisher's own page) for what the page says; the fingerprint is an observation, not a value.
    */
    'watch' => [
        'timeout_seconds' => 30,
        'schedule' => ['frequency' => 'weekly', 'day' => 1, 'at' => '05:20', 'max_age_hours' => (int) env('REFERENCE_WATCH_MAX_AGE_HOURS', 192)],
        'sources' => [
            'cosing_page' => ['url' => 'https://single-market-economy.ec.europa.eu/sectors/cosmetics/cosmetic-ingredient-database_en', 'extractor' => 'page_text', 'confidence' => Confidence::L4RegulatoryDb->value, 'publisher' => 'European Commission, DG GROW, CosIng database'],
            'ifra_amendments' => ['url' => 'https://ifrafragrance.org/initiatives-positions/safe-use-fragrance-science/ifra-standards/ifra-standards-documentation', 'extractor' => 'ifra_amendments', 'confidence' => Confidence::L4RegulatoryDb->value, 'publisher' => 'IFRA (International Fragrance Association)'],
            'wto_tbt_egypt' => ['url' => env('WATCH_WTO_TBT_EGYPT_URL'), 'extractor' => 'page_text', 'confidence' => Confidence::L4RegulatoryDb->value, 'publisher' => 'WTO TBT notifications (Egypt)'],
            'egypt_standards' => ['url' => env('WATCH_EGYPT_STANDARDS_URL'), 'extractor' => 'page_text', 'confidence' => Confidence::L4RegulatoryDb->value, 'publisher' => 'Egyptian Organization for Standardization'],
        ],
    ],
];
