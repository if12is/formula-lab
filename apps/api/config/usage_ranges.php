<?php

use App\Enums\Confidence;

/*
| E-06: reported usage ranges from the EPA Chemicals and Products Database (CPDat, served by ChemExpo). The values in the database come from the
| downloaded file only; this file holds where it is, which product categories are read (a choice of scope, not a number) and what the licence
| says as far as it was READ (anything not read is null and is listed in orchestration/HUMAN-TODO.md).
*/
return [
    'confidence' => Confidence::L5Reference->value,

    'dataset' => 'cpdat',

    'source' => [
        'composition_url' => 'https://comptox.epa.gov/chemexpo/dl_co_chemicals/',
        'landing_url' => 'https://comptox.epa.gov/chemexpo/get_data/',
        'publication_url' => 'https://doi.org/10.1038/sdata.2018.125',
        'publisher' => 'US EPA, Chemical and Products Database (CPDat) via ChemExpo',
        // The zip holds one CSV; its header is checked so a changed layout stops the import instead of reading the wrong column.
        'expected_start' => '/^PK/',
        'csv_name' => 'ChemExpo_bulk_composition_chemicals.csv',
    ],

    /*
    | The PUC (product use category) scope: the detergent and cosmetic categories of ChemExpo. A `null` family reads the whole general category.
    | The product-use-category names are the source's own; the list says which of them Formula Lab's product families fall under.
    */
    'scope' => [
        ['general' => 'Personal care', 'family' => null],
        ['general' => 'Cleaning products and household care', 'family' => null],
        ['general' => 'Home maintenance', 'family' => 'degreaser'],
    ],

    /*
    | Which records are read. Only what the source itself labels "reported" and states as a percent or a weight fraction; a record with no amount,
    | a one-sided amount (only a lower or only an upper bound) or "anything from 0 to 100 %" says nothing about use and is counted, not used.
    */
    'records' => [
        'weight_fraction_type' => 'reported',
        'unit_types' => ['percent', 'weight fraction'],
    ],

    /*
    | How the statistics are worked out. PHP only groups the records and hands whole numbers to the engine (scripts/usage-stats.ts); it never
    | computes a minimum, median or maximum. To keep memory bounded the used records are spread over `buckets` temporary files by the group they
    | belong to, one bucket is read back at a time, and groups go to the engine in batches of at most `batch_groups` groups or `batch_values` values.
    */
    'stats' => [
        'buckets' => 64,
        'batch_groups' => 2000,
        'batch_values' => 200000,
    ],

    /* A download this large is read from the proxy: allow it time (seconds). */
    'download_timeout_seconds' => 900,

    'storage_dir' => 'usage-ranges',

    /* How many rows the import report lists by name. */
    'report_list_limit' => 50,

    'licence' => [
        'licence' => null,
        'statement' => 'ChemExpo "Get Data" page, Disclaimer: "This resource is a compilation of information sourced from many sites, databases, and sources, including U.S. Federal and state sources and international bodies. The data are not reviewed by USEPA - the user must apply judgment in use of the information." and Reference: "Should you use the ChemExpo Knowledgebase to source information and data of value, please cite the app using the URL https://comptox.epa.gov/chemexpo/ and refer to the version number, as well as the publication The Chemical and Products Database, a resource for exposure-relevant data on chemicals in consumer products".',
        'attribution' => 'Source: US EPA, ChemExpo (Chemical and Products Database, CPDat) https://comptox.epa.gov/chemexpo/ ; Isaacs et al., "The Chemical and Products Database, a resource for exposure-relevant data on chemicals in consumer products", Scientific Data 2018, doi:10.1038/sdata.2018.125.',
        'verified' => false,
        'confidence' => Confidence::L5Reference->value,
    ],
];
