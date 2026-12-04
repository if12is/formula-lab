<?php

return [
    'title' => 'Reported usage ranges',
    'description' => 'What manufacturers REPORTED for each substance in each product category (EPA CPDat): how many records, and the lowest, median and highest percent. A statistic of published figures, not a limit and not a recommendation.',
    'dataset_label' => 'CPDat (EPA ChemExpo) reported composition',
    'back' => 'Back to starting points',
    'open' => 'Reported usage ranges (CPDat)',
    'search_placeholder' => 'Search substance, CAS number or product category',
    'empty_title' => 'No usage ranges imported yet',
    'empty_description' => 'Run php artisan etl:cpdat to read them from the EPA download.',
    'notice_title' => 'Reported, not recommended',
    'notice' => 'Each figure is the lowest, median or highest percent (w/w) that products stated for the substance in the category, from records the source labels "reported". A product that states a range counts at its half-way point for the median. Few records mean a weak signal: read the number of records and documents next to every row.',

    'levels' => [
        'family' => 'Product family',
        'type' => 'Product type',
    ],

    'columns' => [
        'substance' => 'Substance',
        'category' => 'Product category',
        'level' => 'Level',
        'records' => 'Records / documents',
        'min' => 'Lowest %',
        'median' => 'Median %',
        'max' => 'Highest %',
        'confidence' => 'Confidence',
    ],

    'filters' => [
        'general' => 'General category',
        'family' => 'Product family',
        'level' => 'Level',
        'records' => 'At least this many records',
        'median' => 'Median (%)',
        'status' => 'Status',
    ],

    'min_records' => [
        '5' => '5 or more',
        '20' => '20 or more',
        '100' => '100 or more',
    ],

    'status' => [
        'current' => 'Current',
        'removed' => 'No longer in the file',
    ],

    'sorts' => [
        'substance' => 'Substance',
        'category' => 'Product category',
        'records' => 'Records',
        'median' => 'Median',
        'max' => 'Highest',
    ],

    'source' => [
        'title' => 'Where this data came from',
        'read_on' => 'Read on',
        'file' => 'File',
        'rows' => 'Rows read {read}, in the detergent and cosmetic categories {scope}, used {used}',
        'excluded' => 'Left out: {list}',
        'groups' => 'Groups: new {new}, changed {changed}, removed {removed}',
        'none' => 'Nothing imported yet.',
        'licence' => 'The reuse terms were not confirmed by a person: attribution is shown here and legal review is still open.',
    ],

    'excluded' => [
        'not_reported' => 'not labelled "reported"',
        'no_amount' => 'no amount stated',
        'other_unit' => 'amount in another unit',
        'no_substance' => 'substance not identified',
        'amount_not_a_fraction' => 'amount not a fraction from 0 to 1',
        'one_sided' => 'only one end of a range stated',
        'range_reversed' => 'range upside down',
        'whole_range' => '"0 to 100 %" (says nothing)',
    ],

    'command' => [
        'done' => 'CPDat: read :read rows, :scope in the detergent and cosmetic categories, :used used; :groups substance x category groups (new :new, changed :changed, removed :removed, unchanged :unchanged). File :sha.',
        'dry_run_done' => 'CPDat (dry run, nothing kept): read :read rows, :scope in scope, :used used; :groups groups (new :new, changed :changed, removed :removed, unchanged :unchanged). File :sha.',
        'unchanged' => 'CPDat: the file is identical to the last import (SHA-256 :sha); nothing to do.',
        'failed' => 'CPDat import failed: :reason',
        'excluded' => 'left out, :reason: :count',
    ],

    'exceptions' => [
        'not_an_archive' => ':file is not a readable zip archive.',
        'missing_part' => ':file does not contain :part.',
        'missing_column' => ':file has no column ":column", so the layout changed and nothing was imported.',
        'no_records' => ':file held no usable record in the detergent and cosmetic categories.',
        'download_failed' => 'Could not download :url (:reason).',
        'statistic_refused' => 'The calculation engine refused the figures of :group (:reason), so nothing was imported.',
    ],
];
