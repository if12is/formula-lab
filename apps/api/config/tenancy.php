<?php

use App\Models\AssistantConsentEvent;
use App\Models\AssistantDisclosure;
use App\Models\AssistantRequest;
use App\Models\AuditLog;
use App\Models\BatchReport;
use App\Models\CalcRun;
use App\Models\CoaExtraction;
use App\Models\CoaExtractionEvent;
use App\Models\CoaExtractionField;
use App\Models\CoaLotLink;
use App\Models\ComplianceRule;
use App\Models\DataQaDecision;
use App\Models\DataQaFinding;
use App\Models\DataQualityRun;
use App\Models\DataQualityUse;
use App\Models\DecisionOverride;
use App\Models\EdaChecklistEntry;
use App\Models\ExchangeRate;
use App\Models\ExportLog;
use App\Models\Formula;
use App\Models\FormulaCostApproval;
use App\Models\FormulaLine;
use App\Models\FormulaProcessCheck;
use App\Models\FormulaProcessStep;
use App\Models\FormulaPublication;
use App\Models\FormulaVersion;
use App\Models\FormulaVersionProvenance;
use App\Models\FormulaVersionTransition;
use App\Models\IfraCertificate;
use App\Models\LabMeasurement;
use App\Models\LabTrial;
use App\Models\MaterialComposition;
use App\Models\PackagingBom;
use App\Models\PackagingBomLine;
use App\Models\PackagingCompatibility;
use App\Models\PerformanceMeasurement;
use App\Models\Price;
use App\Models\PriceList;
use App\Models\PriceListCustomer;
use App\Models\PriceListItem;
use App\Models\ProductionBatch;
use App\Models\ProductionBatchCheck;
use App\Models\ProductionBatchCostSnapshot;
use App\Models\ProductionBatchLine;
use App\Models\ProductionDeviation;
use App\Models\ProductionOrder;
use App\Models\PropertyValue;
use App\Models\RuleSet;
use App\Models\SanadCustomer;
use App\Models\SanadDevice;
use App\Models\SanadOutbox;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\SanadRef;
use App\Models\SanadSupplier;
use App\Models\SanadSyncCursor;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\ShippingDocumentEvent;
use App\Models\ShippingDocumentExtraction;
use App\Models\Source;
use App\Models\SyncChange;
use App\Models\SyncConflict;
use App\Models\SyncConflictDecision;
use App\Models\SyncEntry;
use App\Models\TermsAcceptance;
use App\Models\TestedValueMark;
use App\Models\TierProfile;
use App\Models\TradeMaterial;
use App\Models\UserAccessEvent;

/*
| U-04: multi-tenancy, shared-database pattern. One mechanism (App\Concerns\BelongsToTenant for a table with its own tenant_id, BelongsToTenantThrough for a child
| table that belongs to the tenant of its parent row) narrows every Eloquent query to the signed-in account's tenant (users.tenant_id, App\Support\Tenancy\CurrentTenant)
| and refuses writes that cross tenants. This file is the honest map: every table of the database is in exactly one list, and
| Tests/Feature/Tenancy/TenancyTablesTest.php fails for a table in none (a new table cannot be forgotten) or for a model that does not carry the trait it is listed under.
|
|   scoped         : table => model, the table has its own tenant_id.
|   shared         : the subset of `scoped` where tenant_id is nullable and NULL means "shared catalogue row, readable by every tenant, changed only by the platform tenant"
|                    (the Default tenant). Seeded materials, sources, rule sets are such rows; a tenant's own rows carry its id.
|   through_parent : table => model, no tenant_id of its own; narrowed through its parent row.
|   global         : reference / framework data that is the same for every tenant; never narrowed.
|   not_scoped     : tables that hold tenant data (or may) and are NOT narrowed yet, each with the reason. Empty since 2026-12-10: nothing of U-04 is open.
|
| What the scope does not reach (it is Eloquent only): artisan commands, queue workers and seeders run with no signed-in account and so see every tenant (they are the
| install's own maintenance); a task that is for one tenant narrows itself with CurrentTenant::runAs(). The two machine endpoints are narrowed by their own credential:
| the Sanad device endpoints (AuthenticateSanadDevice) run as the device's tenant and the desktop sync endpoints (AuthenticateSyncLicence) as the licence's tenant, so no
| request of this install is unscoped any more. Validation (FormRequest exists / unique) goes through App\Rules\TenantExists / TenantUnique, which ask the model, so a foreign id
| fails exactly like a missing one (Tests/Feature/Tenancy/TenantRulesUsageTest.php fails for a raw `exists:` / `unique:` rule).
|
| Raw SQL audit (every DB::table / DB::select / whereRaw / selectRaw / join / fromSub in app/, 2026-12-08), what it reads and why it cannot cross tenants:
|   fixed      RuleSetListService::productTypeOptions (read the `rules` table of every tenant: now ComplianceRule through its rule set), LotCoaSql (the "probable certificate"
|              join matched another tenant's certificate of the same Sanad product and lot: now narrowed by tenant_id), IntakeListService shipments_count (counted the shipments
|              of every tenant with the same purchase uuid: now by tenant), the formula-code uniqueness rule (three FormRequests asked the Default tenant
|              whoever was signed in, so a second tenant could not reuse a code the Default tenant held and could not see its own clashes).
|   by design  list services that join or sub-select by a foreign key of a row the scope already narrowed (formulas -> formula_versions, production_batches -> performance_measurements,
|              coa_extractions -> events / fields, price_list_items -> formulas, export_logs -> users, sync conflicts -> decisions, data_qa_findings -> data_qa_decisions by the
|              fingerprint of a finding the tenant can see): the outer rows are scoped, the joined row is the one the key names.
|   by id      TenantKeyring::tenantIdForVersion and the composition encryption / desktop snapshot readers (MirrorRowReader, PlanSyncGroupsAction, BuildDesktopSnapshotAction,
|              EncryptTenantCompositionsAction, DatasetSnapshotService) read raw rows of ONE tenant named by a licence / command argument, filtering by that tenant's id themselves.
|   global     reference-data raw queries (cosing, ifra, obf, pubchem, usage ranges, ETL), framework tables (sessions are read through their account, idempotency keys are scoped by
|              the bearer token, jobs, cache) and monitoring counts (queue size, DB ping): same for every tenant.
| A dedicated database for a large customer is documented in plan/02-specs/multi-tenancy.md; it is not implemented.
*/
return [
    'scoped' => [
        'formulas' => Formula::class,
        'price_lists' => PriceList::class,
        'lab_trials' => LabTrial::class,
        'decision_overrides' => DecisionOverride::class,
        'tested_value_marks' => TestedValueMark::class,
        'production_orders' => ProductionOrder::class,
        'production_batches' => ProductionBatch::class,
        'production_batch_cost_snapshots' => ProductionBatchCostSnapshot::class,
        'batch_reports' => BatchReport::class,
        'formula_publications' => FormulaPublication::class,
        'formula_cost_approvals' => FormulaCostApproval::class,
        'tier_profiles' => TierProfile::class,
        'export_logs' => ExportLog::class,
        'coa_extractions' => CoaExtraction::class,
        'coa_lot_links' => CoaLotLink::class,
        'data_quality_runs' => DataQualityRun::class,
        'shipping_document_extractions' => ShippingDocumentExtraction::class,
        'performance_measurements' => PerformanceMeasurement::class,
        'sanad_products_cache' => SanadProduct::class,
        'sanad_suppliers_cache' => SanadSupplier::class,
        'sanad_customers_cache' => SanadCustomer::class,
        'sanad_purchase_lines' => SanadPurchaseLine::class,
        'sanad_refs' => SanadRef::class,
        'sanad_devices' => SanadDevice::class,
        'sanad_sync_cursors' => SanadSyncCursor::class,
        'sync_conflicts' => SyncConflict::class,
        'sync_entries' => SyncEntry::class,
        'sync_changes' => SyncChange::class,
        // The append-only trails (U-04, 2026-12-10): tenant_id NOT NULL, BelongsToTenantTrail. The platform's own work (artisan, queue, seeders) is the Default tenant's.
        'audit_log' => AuditLog::class,
        'user_access_events' => UserAccessEvent::class,
        'terms_acceptances' => TermsAcceptance::class,
        'assistant_consent_events' => AssistantConsentEvent::class,
        'assistant_disclosures' => AssistantDisclosure::class,
        'data_qa_decisions' => DataQaDecision::class,
        // tenant_id nullable: the shared catalogue plus each tenant's own rows.
        'trade_materials' => TradeMaterial::class,
        'prices' => Price::class,
        'property_values' => PropertyValue::class,
        'sources' => Source::class,
        'rule_sets' => RuleSet::class,
        'exchange_rates' => ExchangeRate::class,
        'packaging_compatibilities' => PackagingCompatibility::class,
        'ifra_certificates' => IfraCertificate::class,
        'packaging_boms' => PackagingBom::class,
        'packaging_bom_lines' => PackagingBomLine::class,
        'shipments' => Shipment::class,
        'shipment_lines' => ShipmentLine::class,
        'shipment_charges' => ShipmentCharge::class,
        'assistant_requests' => AssistantRequest::class,
        'calc_runs' => CalcRun::class,
        'data_qa_findings' => DataQaFinding::class,
    ],

    'shared' => [
        // sync_changes: NULL = the pointer to a shared catalogue row, which every tenant's device receives (the trigger writes it).
        'sync_changes',
        'trade_materials', 'prices', 'property_values', 'sources', 'rule_sets', 'exchange_rates', 'packaging_compatibilities', 'ifra_certificates',
        'packaging_boms', 'packaging_bom_lines', 'shipments', 'shipment_lines', 'shipment_charges', 'assistant_requests', 'calc_runs', 'data_qa_findings',
    ],

    'through_parent' => [
        'formula_versions' => FormulaVersion::class,
        'formula_lines' => FormulaLine::class,
        'formula_process_steps' => FormulaProcessStep::class,
        'formula_process_checks' => FormulaProcessCheck::class,
        'formula_version_transitions' => FormulaVersionTransition::class,
        'formula_version_provenances' => FormulaVersionProvenance::class,
        // U-04 (2026-12-10): a queued Sanad item belongs to the tenant of its device; the worker that drains it runs with no account and so sees all of them.
        'sanad_outbox' => SanadOutbox::class,
        'eda_checklist_entries' => EdaChecklistEntry::class,
        'production_batch_lines' => ProductionBatchLine::class,
        'production_batch_checks' => ProductionBatchCheck::class,
        'production_deviations' => ProductionDeviation::class,
        'lab_measurements' => LabMeasurement::class,
        'price_list_items' => PriceListItem::class,
        'price_list_customers' => PriceListCustomer::class,
        'rules' => ComplianceRule::class,
        'coa_extraction_events' => CoaExtractionEvent::class,
        'coa_extraction_fields' => CoaExtractionField::class,
        'shipping_document_events' => ShippingDocumentEvent::class,
        'sync_conflict_decisions' => SyncConflictDecision::class,
        'data_quality_uses' => DataQualityUse::class,
        // U-06: the components of a trade material (its own or the shared catalogue's) follow the material; a shared material's are changed only by the platform tenant.
        'material_compositions' => MaterialComposition::class,
    ],

    'global' => [
        'backup_runs' => 'log of the backups, verifications and restore tests of THIS INSTALL (the whole database, every tenant together, one encrypted file): it records the platform operator\'s own operations, holds no tenant row, and is read only by the monitoring and deploy checks and the `backup:*` commands, never by a tenant screen',
        'substances' => 'reference data of substances (CAS, INCI), the same for every tenant',
        'cosing_entries' => 'regulatory reference data (CosIng)',
        'ifra_standards' => 'regulatory reference data (IFRA)',
        'ifra_standard_limits' => 'regulatory reference data (IFRA)',
        'ifra_categories' => 'regulatory reference data (IFRA)',
        'ifra_product_types' => 'regulatory reference data (IFRA)',
        'codex_oil_values' => 'regulatory reference data (Codex)',
        'frame_formulation_limits' => 'regulatory reference data (frame formulations)',
        'did_entries' => 'regulatory reference data (DID list)',
        'obf_products' => 'Open Beauty Facts market data',
        'obf_product_ingredients' => 'Open Beauty Facts market data',
        'pubchem_compounds' => 'PubChem reference data',
        'soap_oil_records' => 'soapformulator.com open oil database (reference data)',
        'usage_ranges' => 'reported usage ranges, reference data',
        'usage_range_imports' => 'reference import log',
        'reference_imports' => 'reference import log',
        'reference_watch_checks' => 'log of the looks at the publishers\' announcement pages (X-02, X-03): the same pages for every tenant, nothing of a tenant in it',
        'reference_watch_acknowledgements' => 'who read a flagged change of a watched page (X-02, X-03): the install\'s own review of reference data, an account id and a note, nothing of a tenant\'s formulas',
        'etl_runs' => 'reference import log',
        'dataset_versions' => 'versions of the shared reference datasets',
        'product_families' => 'registry loaded from a versioned data file',
        'formula_templates' => 'registry loaded from a versioned data file',
        'starting_points' => 'sourced suggestions loaded from a versioned data file',
        'starting_formulas' => 'sourced suggestions loaded from a versioned data file',
        'lab_protocols' => 'test protocol templates (steps, instrument, unit) seeded from config/lab.php, the same for every tenant; no tenant defines its own',
        'tax_regimes' => 'reference data loaded from a seeder',
        'tenants' => 'the tenants themselves',
        'users' => 'accounts carry tenant_id and are narrowed by hand (UserListService, the `user` route binding, EnsureAnotherOwnerAction): the scope is resolved from them',
        'migrations' => 'framework',
        'cache' => 'framework',
        'cache_locks' => 'framework',
        'jobs' => 'framework',
        'job_batches' => 'framework',
        'failed_jobs' => 'framework',
        'password_reset_tokens' => 'framework',
        'sessions' => 'framework; a session row is keyed by its account and read only through that account (App\Actions\Account)',
        'idempotency_keys' => 'transport bookkeeping',
    ],

    // Empty since 2026-12-10: every table is narrowed or classified, so U-04 has no open table. A table that holds tenant data and is not narrowed yet goes here, with its reason.
    'not_scoped' => [],
];
