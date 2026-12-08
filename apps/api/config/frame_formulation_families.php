<?php

/*
| E-03 / M-04 (reference only): which UK frame formulation (by its number in the service's index, e.g. 10.1) a Formula Lab product family could be
| held against. This is a NAME match, not a number: no limit is in this file and nothing here is enforced (M-04 is not built on it yet).
|   named    = the formulation's own name is the product type ("10.1 Shampoo", "2.9 Liquid soap").
|   inferred = the family is assumed to fall under a generic formulation ("1.1 Skin care cream, lotion, gel"); a regulatory reviewer must confirm it.
| A family that is not listed has no candidate: the detergents, disinfectants and air-care families are not cosmetic products (the UK service has
| no category for them) and "mask" is not named by any formulation. The UK service's index lists 9.1 "Sunscreen cream, lotion" for sunscreen; that
| category is not read by default, so the coverage shows it as a candidate that is not imported.
*/
return [
    'confidence' => 'inferred; review pending (orchestration/HUMAN-TODO.md, E-03)',

    'families' => [
        'shampoo' => ['basis' => 'named', 'formulations' => ['10.1']],
        'conditioner' => ['basis' => 'named', 'formulations' => ['10.4']],
        'hand_soap' => ['basis' => 'named', 'formulations' => ['2.9']],
        'shower_gel' => ['basis' => 'named', 'formulations' => ['2.10']],
        'bar_soap' => ['basis' => 'named', 'formulations' => ['2.8']],
        'cleansing_cream' => ['basis' => 'named', 'formulations' => ['2.6']],
        'face_wash' => ['basis' => 'inferred', 'formulations' => ['2.1', '2.5']],
        'cleansing_foam' => ['basis' => 'inferred', 'formulations' => ['2.1']],
        'lotion' => ['basis' => 'inferred', 'formulations' => ['1.1']],
        'cream' => ['basis' => 'inferred', 'formulations' => ['1.1']],
        'face_cream' => ['basis' => 'inferred', 'formulations' => ['1.1']],
        'hand_cream' => ['basis' => 'inferred', 'formulations' => ['1.1']],
        'body_butter' => ['basis' => 'inferred', 'formulations' => ['1.5']],
        'moisturising_gel' => ['basis' => 'inferred', 'formulations' => ['1.1', '1.3']],
        'hair_moisturiser' => ['basis' => 'inferred', 'formulations' => ['10.6']],
        'sunscreen' => ['basis' => 'named', 'formulations' => ['9.1']],
    ],

    /*
    | M-04 (reference only): the four product types the constraint view is asked for, each mapped to the family above whose candidate formulations it
    | reads. No number is here. A product type whose candidate is not stored shows "not imported", never a guessed range.
    */
    'product_types' => [
        'cream' => 'cream',
        'lotion' => 'lotion',
        'gel' => 'moisturising_gel',
        'butter' => 'body_butter',
    ],
];
