<?php

/*
| The number chips of the assistant panel (S-08): which figures of a tool's own answer the panel shows as chips, so a number on screen is the engine's
| (with its unit, confidence level and a link to where it comes from) and never the model's wording. The builder (App\Support\Assistant\AssistantChipBuilder)
| reads only the tool results of the turn; nothing here is a value, only paths into those results.
|
| Per tool, a list of specs:
|   label       lang key under assistant_ui.chips.labels
|   from        path to a list of rows (the chip is made once per row); omit it for one chip from the result itself
|   value       path of the figure inside the row (a chip with no value is skipped, unless `link` is true)
|   unit        a literal unit, or a template with {path} parts read from the row ("{currency}/{perUnit}"); a part that is missing drops the unit
|   subject     path of the name the figure belongs to (a material)
|   confidence  path of the confidence level (L1_coa_batch ... L7_estimate), or a literal level written as "=L7_estimate"
|   source      path of the source's title
|   href        [route, param, path]: a named route and the id read from the row; a path starting with "$" is read from the whole result
|   link        true: a chip that only points at a screen (a draft to review), with no figure
| Paths are dot paths (numbers index a list).
*/
return [
    'max_chips' => 24,

    'tools' => [
        'calculate_formula' => [
            ['label' => 'formula_cost', 'value' => 'data.total.value', 'unit' => '{data.total.unit}'],
            ['label' => 'material_price', 'from' => 'data.lines', 'subject' => 'material', 'value' => 'priceEgpPerKg', 'unit' => 'EGP/kg', 'confidence' => 'quote.confidence', 'source' => 'quote.source', 'href' => ['materials.show', 'material', 'materialId']],
        ],
        'optimize_tier' => [
            ['label' => 'tier_cost', 'value' => 'data.costPerKg', 'unit' => 'EGP/kg'],
            ['label' => 'tier_line_cost', 'from' => 'data.formula', 'subject' => 'material', 'value' => 'costEGPperKg', 'unit' => 'EGP/kg', 'confidence' => 'confidence', 'href' => ['materials.show', 'material', 'materialId']],
        ],
        'landed_cost' => [
            ['label' => 'delivered_cost', 'from' => 'data.shipment.lines', 'subject' => 'material', 'value' => 'deliveredUnitCostEgpPerKg', 'unit' => 'EGP/kg', 'confidence' => 'confidence', 'href' => ['shipments.show', 'shipment', '$data.shipment.shipmentId']],
            ['label' => 'delivered_cost', 'from' => 'data.materials', 'subject' => 'material', 'value' => 'deliveredCostEgpPerKg', 'unit' => 'EGP/kg', 'confidence' => 'delivered.confidence', 'source' => 'delivered.shipment', 'href' => ['shipments.show', 'shipment', 'delivered.shipmentId']],
            ['label' => 'quote_price', 'from' => 'data.materials', 'subject' => 'material', 'value' => 'priceEgpPerKg', 'unit' => 'EGP/kg', 'confidence' => 'quote.confidence', 'source' => 'quote.source', 'href' => ['materials.show', 'material', 'materialId']],
        ],
        'packaging_bom' => [
            ['label' => 'packaging_cost', 'value' => 'data.total.value', 'unit' => '{data.total.unit}'],
        ],
        'price_waterfall' => [
            ['label' => 'shelf_price', 'value' => 'data.consumerPrice.value', 'unit' => 'EGP'],
            ['label' => 'max_unit_cost', 'value' => 'data.maxUnitCost', 'unit' => 'EGP'],
            ['label' => 'max_formula_cost', 'value' => 'data.maxFormulaCostPerKg', 'unit' => 'EGP/kg'],
        ],
        'get_material' => [
            ['label' => 'stored_price', 'from' => 'data.materials', 'subject' => 'name', 'value' => 'prices.0.amount', 'unit' => '{prices.0.currency}/{prices.0.perUnit}', 'confidence' => 'prices.0.confidence', 'source' => 'prices.0.source', 'href' => ['materials.show', 'material', 'id']],
        ],
        'convert_units' => [
            ['label' => 'converted', 'value' => 'data.value', 'unit' => '{data.unit}'],
        ],
        'extract_coa' => [
            ['label' => 'coa_draft', 'link' => true, 'confidence' => '=L7_estimate', 'href' => ['coa.show', 'extraction', 'data.extractionId']],
        ],
        'extract_shipping_document' => [
            ['label' => 'shipping_draft', 'link' => true, 'confidence' => '=L7_estimate', 'href' => ['shipping-documents.show', 'extraction', 'data.extractionId']],
        ],
    ],
];
