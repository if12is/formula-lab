<?php

use App\Models\ComplianceRule;
use App\Models\EdaChecklistEntry;
use App\Models\Formula;
use App\Models\FormulaLine;
use App\Models\FormulaProcessCheck;
use App\Models\FormulaProcessStep;
use App\Models\FormulaVersion;
use App\Models\IfraCertificate;
use App\Models\LabProtocol;
use App\Models\LabTrial;
use App\Models\MaterialComposition;
use App\Models\PackagingBom;
use App\Models\PackagingBomLine;
use App\Models\PackagingCompatibility;
use App\Models\Price;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchLine;
use App\Models\ProductionDeviation;
use App\Models\ProductionOrder;
use App\Models\PropertyValue;
use App\Models\RuleSet;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Source;
use App\Models\Substance;
use App\Models\TierProfile;
use App\Models\TradeMaterial;

/*
| Y-07: every table that holds quality evidence, and how it is protected. A table is either
|   append_only : a PostgreSQL trigger (fl_reject_modification) refuses UPDATE, DELETE and TRUNCATE; a change is a new row; or
|   audited     : its model uses App\Concerns\Auditable, so every create/update/delete writes who, when, before, after and why
|                 into audit_log (itself append-only).
| `outside` lists the tables that are not quality evidence, with the reason. Tests/Feature/Quality/QualityTablesTest.php fails
| for any table in the database that is in none of the three lists, so a new table cannot be forgotten.
*/
return [
    'append_only' => [
        'assistant_consent_events',
        'assistant_disclosures',
        'audit_log',
        'backup_runs',
        'calc_runs',
        'coa_extraction_events',
        'coa_extraction_fields',
        'coa_extractions',
        'coa_lot_links',
        'data_qa_decisions',
        'data_quality_runs',
        'data_quality_uses',
        'dataset_versions',
        'decision_overrides',
        'etl_runs',
        'sync_conflict_decisions',
        'sync_conflicts',
        'sync_entries',
        'export_logs',
        'formula_cost_approvals',
        'formula_publications',
        'formula_version_provenances',
        'formula_version_transitions',
        'lab_measurements',
        'performance_measurements',
        'reference_watch_acknowledgements',
        'reference_watch_checks',
        'production_batch_checks',
        'production_batch_cost_snapshots',
        'batch_reports',
        'shipping_document_events',
        'shipping_document_extractions',
        'terms_acceptances',
        'user_access_events',
        'tested_value_marks',
    ],

    /* table => model class that carries the Auditable trait. */
    'audited' => [
        'formulas' => Formula::class,
        'formula_versions' => FormulaVersion::class,
        'formula_lines' => FormulaLine::class,
        'formula_process_steps' => FormulaProcessStep::class,
        'formula_process_checks' => FormulaProcessCheck::class,
        'production_orders' => ProductionOrder::class,
        'production_batches' => ProductionBatch::class,
        'production_batch_lines' => ProductionBatchLine::class,
        'production_deviations' => ProductionDeviation::class,
        'lab_trials' => LabTrial::class,
        'lab_protocols' => LabProtocol::class,
        'rule_sets' => RuleSet::class,
        'rules' => ComplianceRule::class,
        'ifra_certificates' => IfraCertificate::class,
        'packaging_compatibilities' => PackagingCompatibility::class,
        'packaging_boms' => PackagingBom::class,
        'packaging_bom_lines' => PackagingBomLine::class,
        'shipments' => Shipment::class,
        'shipment_lines' => ShipmentLine::class,
        'shipment_charges' => ShipmentCharge::class,
        'material_compositions' => MaterialComposition::class,
        'property_values' => PropertyValue::class,
        'substances' => Substance::class,
        'trade_materials' => TradeMaterial::class,
        'sources' => Source::class,
        'prices' => Price::class,
        'tier_profiles' => TierProfile::class,
        'eda_checklist_entries' => EdaChecklistEntry::class,
    ],

    'outside' => [
        'users' => 'accounts (U-01), not quality evidence; every creation, role change, disable and sign-in is in the append-only user_access_events',
        'password_reset_tokens' => 'framework',
        'sessions' => 'framework',
        'cache' => 'framework',
        'cache_locks' => 'framework',
        'jobs' => 'framework',
        'job_batches' => 'framework',
        'failed_jobs' => 'framework',
        'tenants' => 'account structure',
        'idempotency_keys' => 'transport bookkeeping',
        'sync_changes' => 'change feed behind GET /api/sync/pull: pointer rows (table, record, op) written by triggers; holds no values, so it is transport bookkeeping, not evidence',
        'product_families' => 'reference registry loaded from a versioned data file (packages/engine/data)',
        'formula_templates' => 'reference registry loaded from a versioned data file (packages/engine/data)',
        'starting_points' => 'sourced suggestions loaded from a versioned data file (packages/engine/data/starting-points); every row carries its source, quote and confidence',
        'starting_formulas' => 'sourced suggestions loaded from a versioned data file (packages/engine/data/starting-points); never approved or verified here',
        'tax_regimes' => 'reference data loaded from a seeder; the sources it cites are audited',
        'exchange_rates' => 'commercial rate, audited through its model; not a quality record',
        'price_lists' => 'commercial, audited through its model; the trade itself lives in Sanad',
        'price_list_items' => 'commercial, audited through its model; the trade itself lives in Sanad',
        'price_list_customers' => 'commercial assignment that lives in Sanad',
        'reference_imports' => 'record of each etl:* run: source URL, retrieval date, document version, raw-file SHA-256, counts and gaps; written only by the importer',
        'cosing_entries' => 'regulatory reference data read from the CosIng CSV export by etl:cosing; every row carries its source, retrieval date, document version and confidence; a vanished row is marked removed, never deleted',
        'ifra_standards' => 'regulatory reference data read from the IFRA standards overview by etl:ifra; every row carries its source, retrieval date, amendment and confidence',
        'ifra_standard_limits' => 'limits of the IFRA standards per product category, rewritten with their standard by etl:ifra; the history is in reference_imports',
        'codex_oil_values' => 'ranges typed in from Codex CXS 210/211 by etl:codex; every row carries its source URL, page, retrieval date, version, confidence and review flag; a vanished row is marked removed, never deleted; the history is in reference_imports',
        'frame_formulation_limits' => 'UK frame-formulation limits read by etl:frame-formulations; every row carries its source page URL, retrieval date, the maximum as printed, the basis as the column header states it and confidence; a vanished row is marked removed, never deleted; the history is in reference_imports',
        'did_entries' => 'DID list entries typed in by etl:did; every row carries its source URL, parameter pages, retrieval date, version, confidence and review flag; a vanished row is marked removed, never deleted; the history is in reference_imports',
        'obf_products' => 'Open Beauty Facts products sold in Egypt, read by etl:obf as a SEPARATE market-analysis dataset (never a compliance source, never joined to the material or usage data); every row carries its product page URL, retrieval date, confidence L6 and the dump\'s own modification day; a vanished row is marked removed, never deleted; the history is in reference_imports',
        'pubchem_compounds' => 'what PubChem answered for each base substance CAS, read by etl:pubchem; every row carries its compound page URL, CID, retrieval date and confidence L4; a CAS that left the list is marked removed, never deleted; a substance\'s own value is only filled where empty (recorded in applied_fields) and a disagreement is listed in the quality report; the history is in reference_imports',
        'soap_oil_records' => 'the soapformulator.com open oil database (ODbL), read by etl:soap-oils as an L6 reference to compare with the Codex ranges; every row carries its record page URL, the primary document it cites, retrieval date and confidence L6; a record that left the file is marked removed, never deleted; the comparison with Codex is computed from this table and codex_oil_values (nothing about it is stored) and a disagreement is listed in the quality report; the history is in reference_imports',
        'obf_product_ingredients' => 'ingredient order of an Open Beauty Facts product (position 1 is the first on the pack), rewritten with its product by etl:obf; the history is in reference_imports',
        'ifra_categories' => 'IFRA product categories read from the IFRA guidance by etl:ifra, with source, retrieval date and confidence',
        'ifra_product_types' => 'product types the IFRA guidance places in each category, read by etl:ifra, with source, retrieval date and confidence',
        'usage_ranges' => 'reported usage ranges (min / median / max percent per substance and product category) computed by etl:cpdat from the EPA CPDat download; every row carries its source URL, retrieval date, record kind and confidence; a vanished row is marked removed, never deleted; the history is in usage_range_imports',
        'usage_range_imports' => 'record of each etl:cpdat run: source URL, retrieval date, raw-file SHA-256, row counts with the reason for every exclusion, and group counts; written only by the importer',
        'sanad_refs' => 'Sanad integration cache',
        'sanad_products_cache' => 'Sanad integration cache',
        'sanad_suppliers_cache' => 'Sanad integration cache',
        'sanad_customers_cache' => 'Sanad integration cache',
        'sanad_purchase_lines' => 'Sanad integration cache',
        'sanad_sync_cursors' => 'Sanad integration bookkeeping (where the last pull stopped)',
        'sanad_devices' => 'Sanad integration link',
        'sanad_outbox' => 'Sanad integration queue',
        'data_qa_findings' => 'derived: the engine\'s latest detection, rewritten by every scan; the decisions on it are in data_qa_decisions (append-only)',
        'assistant_requests' => 'usage log of the assistant (tokens, cost, status); holds no formula, question or reply',
        'migrations' => 'framework',
    ],
];
