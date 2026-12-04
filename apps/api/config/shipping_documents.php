<?php

/*
| Shipping-document reading (P-12): Claude Haiku reads a supplier's commercial invoice or bill of lading and proposes a DRAFT shipment; a person
| confirms every row on a review screen before a shipment exists, and the engine (G-07) computes the landed cost afterwards. Nothing here is a
| commercial or regulatory number: these are app limits and spelling aliases.
*/
return [
    /* Where an uploaded document is kept (a private disk: a download goes through the app) and which files are accepted. App limits. */
    'disk' => 'local',
    'directory' => 'shipping-documents',
    'file' => [
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        'max_kb' => (int) env('SHIPPING_DOCUMENT_MAX_FILE_KB', 10240),
    ],

    /* Most material lines and most charges one document may yield, and the longest answer the model may write. */
    'max_lines' => 60,
    'max_charges' => 20,
    'max_output_tokens' => (int) env('SHIPPING_DOCUMENT_MAX_OUTPUT_TOKENS', 4096),

    /* Spelling of a mass unit as printed (lower-cased, spaces removed) => the unit a shipment line stores. Spelling only: never a conversion factor. */
    'unit_aliases' => [
        'kg' => 'kg',
        'kgs' => 'kg',
        'kilogram' => 'kg',
        'kilograms' => 'kg',
        'كجم' => 'kg',
        'g' => 'g',
        'gr' => 'g',
        'gram' => 'g',
        'grams' => 'g',
        'mg' => 'mg',
    ],
];
