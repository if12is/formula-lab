<?php

/*
| G-06: how the actual purchase price of a material is computed from the Sanad purchase mirror.
*/
return [
    /*
    | Physical identity of a Sanad base unit: kilograms in ONE of it, keyed by the lower-cased unit name Sanad shows. These are
    | definitions of weight units, not business data. A base unit that is not here (a litre, a piece) cannot be turned into kg
    | without a density or a unit weight, so the engine reports it missing instead of guessing.
    */
    'base_unit_kg' => [
        'kg' => '1',
        'كجم' => '1',
        'كيلو' => '1',
        'كيلوجرام' => '1',
        'g' => '0.001',
        'جم' => '0.001',
        'جرام' => '0.001',
        'طن' => '1000',
        'ton' => '1000',
    ],

    /* Title of the system source that stands for "Sanad purchases" on a cost line (kind sanad_purchases). */
    'source_title' => 'Sanad purchases',

    /* Lines a page of the material's purchase tab shows. */
    'list_per_page' => 25,
];
