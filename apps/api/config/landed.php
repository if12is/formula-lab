<?php

/*
| Landed cost (G-07, G-08): the delivered cost of a purchased material = invoice price + its share of the shipment's freight, duty, clearance,
| financing, insurance and port charges (+ input VAT when it is not recoverable). The engine (packages/engine/src/landed) does the arithmetic;
| this file holds only what a screen offers as a starting point.
|
| NOTHING here is a regulatory or commercial figure. Every entry is an OPERATIONAL DEFAULT that the person recording a shipment can change per
| charge, and each charge row stores the basis and the VAT flag it was actually saved with. No duty rate, tax rate or fee is listed here: duty
| rates come from the shipment line (HS table: task E-14), VAT rates and regimes from config/tax.php and the tax_regimes table.
*/
return [
    /*
    | The basis a new charge of each type is spread over the lines by, and whether VAT is charged on it too (it is then part of the VAT base).
    | `vat_base` is a starting point to be confirmed by the accountant (orchestration/HUMAN-TODO.md, G-08): it is not a legal ruling.
    */
    'charge_defaults' => [
        'freight' => ['basis' => 'weight', 'vat_base' => true],
        'duty' => ['basis' => 'value', 'vat_base' => true],
        'clearance' => ['basis' => 'value', 'vat_base' => false],
        'financing' => ['basis' => 'value', 'vat_base' => false],
        'insurance' => ['basis' => 'value', 'vat_base' => true],
        'port' => ['basis' => 'weight', 'vat_base' => false],
        'other' => ['basis' => 'value', 'vat_base' => false],
    ],

    /* Decimal places an allocated charge is split in (the smallest coin: 2). A charge typed with more places is refused, never rounded. */
    'allocation_places' => 2,

    /* Which price the cost report costs materials with when nothing is chosen: the stored price quote. The delivered cost is used only when asked for. */
    'default_price_basis' => 'quote',

    /* Newest shipments a material's price area lists. */
    'material_shipments_limit' => 5,
];
