<?php

/*
| G-06: the "actual purchase prices" tab of a material page. Read-only data from Sanad purchases; every figure is the engine's.
| {name} placeholders are filled by the frontend.
*/
return [
    'title' => 'Actual purchase prices',
    'tab' => 'Actual purchase prices',
    'intro' => 'The material\'s real purchases from Sanad (read-only; nothing is written back). The engine works out the quantity-weighted average price of the received lines in the window, and every line says whether it was used, excluded and why. The window is the date filter.',
    'search_placeholder' => 'Search supplier, invoice number or batch number',
    'kg' => 'kg',
    'not_linked_title' => 'The material is not linked to a Sanad product',
    'not_linked_description' => 'Link the material to its Sanad product first; its purchases then show here.',
    'empty_title' => 'Sanad has no purchases of this material yet',
    'empty_description' => 'Once a purchase invoice of the product is recorded in Sanad and synced, it shows here and counts in the average. Until then costs stay on the recorded price quotes.',
    'summary' => [
        'title' => 'Actual weighted-average purchase price',
        'average' => 'Actual weighted-average purchase price per kg',
        'unit' => 'EGP per kg (before VAT)',
        'no_average' => 'No average: see what is missing below',
        'source' => 'Sanad purchases',
        'dated' => 'Latest invoice {date}',
        'note' => 'Price = total net cost of the received lines ÷ their total kg, before VAT. The quantity used is the invoiced one. A cancelled, returned or not yet received purchase is left out.',
        'window' => 'Window',
        'window_all' => 'All purchases',
        'window_range' => 'From {from} to {to}',
        'lines' => 'Lines',
        'lines_value' => '{used} used, {excluded} excluded, {missing} missing',
        'kg_total' => 'Total kg',
        'net_total' => 'Total net cost (EGP)',
    ],
    'columns' => [
        'date' => 'Invoice',
        'supplier' => 'Supplier',
        'quantity' => 'Quantity',
        'unit_cost' => 'Unit price',
        'price_per_kg' => 'Per kg',
        'treatment' => 'In the average?',
    ],
    'filters' => [
        'supplier' => 'Supplier',
        'status' => 'Invoice status',
        'treatment' => 'Treatment',
        'window' => 'Window',
    ],
    'sorts' => [
        'date' => 'Date',
        'supplier' => 'Supplier',
        'quantity' => 'Quantity',
        'unit_cost' => 'Unit price',
    ],
    'verdict' => [
        'used' => 'Used',
        'excluded' => 'Excluded',
        'missing' => 'Missing',
    ],
    'status' => [
        'received' => 'Received',
        'cancelled' => 'Cancelled',
        'returned' => 'Returned',
    ],
    'cost_report' => [
        'no_purchase_price' => 'No usable received Sanad purchases for this material (or a unit with no declared conversion). The purchase tab says why.',
        'title' => 'Costed with the actual purchase price',
        'description' => 'Each material is priced at its weighted-average actual price from Sanad purchases (read only). A material with no usable purchases is a gap, never priced from a quote. This view is for comparison: the approved cost is always on the stored quotes.',
        'window_from' => 'Purchases from',
        'window_to' => 'Purchases until',
    ],
];
