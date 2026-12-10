# Multi-tenancy (U-04)

Status: PARTIAL. Shared-database pattern built and the validation / machine-endpoint / raw-SQL leaks closed (2026-12-08); eleven tables still not narrowed and the dedicated-database option documented only (see "What is and is not narrowed").

## Decision (owner, 2026-12-07)
- The licence carries a stable `tenant_id` (`tenants.id`); the install keeps a "Default" tenant (`config/formula.php` `default_tenant_name`) so a single-tenant install behaves exactly as before.
- Shared database first. A dedicated database for a large customer is an option for later.

## Shared database (built)
- `users.tenant_id` (NOT NULL, FK to `tenants`): an account belongs to one tenant. It is never mass assignable and no request carries a tenant.
- `App\Support\Tenancy\CurrentTenant`: the tenant of the signed-in account. With nobody signed in (artisan, queue, seeders, machine endpoints) nothing is narrowed.
- One mechanism, two traits:
  - `App\Concerns\BelongsToTenant` for a table with its own `tenant_id`: global `TenantScope` on every Eloquent query, `tenant_id` stamped on create (when someone is signed in), writes to another tenant's row, moving a row between tenants, and a tenant (other than the platform tenant) changing a shared row are refused with `TenantIsolationException`.
  - `App\Concerns\BelongsToTenantThrough` for a child table without `tenant_id`: narrowed through its parent row (`TenantParentScope`), and a child cannot be created under a parent the tenant cannot see.
- Shared catalogue rows: where `tenant_id` is nullable, a NULL row (seeded materials, sources, rule sets, prices) is readable by every tenant and changed only by the platform tenant (the Default tenant). A tenant's own rows carry its id.
- Reference and regulatory data (substances, CosIng, IFRA, Codex, DID, frame formulations, OBF, PubChem, usage ranges, registries) stays global.
- `config/tenancy.php` classifies every table (`scoped`, `shared`, `through_parent`, `global`, `not_scoped` with a reason); `tests/Feature/Tenancy/TenancyTablesTest.php` fails for a table in no list.
- Accounts are narrowed by hand (the scope is resolved from them): the Users list, the `user` route binding and the "last active owner" rule are per tenant.
- `EnsureDefaultTenantAction` now answers "the tenant for what is created now" (the signed-in account's tenant, else Default), so every service that used it follows the account without change.

## What is and is not narrowed
See `config/tenancy.php`.
- **Validation (closed 2026-12-08).** Every FormRequest asks "exists" / "is taken" through `App\Rules\TenantExists` / `TenantUnique` (one source of truth, 31 raw `exists:` rules replaced). They query the model, so the tenant scope applies and a foreign id fails with the same message as a missing one. With nobody signed in the question is asked as the Default tenant. `TenantRulesUsageTest` fails for a raw rule (allowed: account e-mail and substance CAS, unique across the install on purpose).
- **Machine endpoints (closed 2026-12-08).** The Sanad device endpoints run as the device's tenant and the desktop sync endpoints as the licence's tenant (`CurrentTenant::runAs` in the middleware). Artisan, queue workers and seeders stay unscoped on purpose (the install's own maintenance).
- **Raw SQL (audited 2026-12-08).** The table in `config/tenancy.php` lists every raw use and why it cannot cross tenants; four real leaks were fixed (rule-set product-type options, the probable-certificate join, the intake shipments count, formula-code uniqueness checked against the Default tenant whoever was signed in).
- **Not narrowed yet (open), each with the reason in `config/tenancy.php`:** `sync_changes`, `sanad_outbox` (keyed by the tenant-bound device), `audit_log`, `user_access_events`, `terms_acceptances`, the assistant consent/disclosure trails, `backup_runs`, `data_qa_decisions`. (2026-12-10: `eda_checklist_entries` now follows its formula; `lab_protocols` is global install-defined reference data, no tenant defines its own.) Most need a `tenant_id` column and a backfill; `audit_log` reading per tenant is the largest.

## Dedicated database (documentation only, not implemented)
For a customer that must not share a database:
1. One database (and one deployment configuration) per tenant; `tenants` holds a single row (the tenant) in it, the licence's `tenant_id` equals that row's id, and the same code runs unchanged: the scope narrows to the only tenant present.
2. Provisioning: create the database, `php artisan migrate --force`, seed the shared catalogue and reference data (`etl:*` imports), `php artisan user:create-owner`, install the customer's licence. Backups (`backup:*`) and the master key (`APP_MASTER_KEY`, U-02) are per deployment.
3. Moving a tenant out of the shared database: export its rows by `tenant_id` (and its child rows through their parents), import into the new database, re-key the composition encryption (`crypto:*`), then retire the rows in the shared database.
4. A connection-per-tenant switch inside one deployment (resolving the connection from the account's tenant) is deliberately not built: it needs a connection resolver for queues and commands and a migration runner per tenant, which the single-deployment-per-customer model avoids.
Open decision for the owner: whether large customers get a separate deployment (the model above) or a connection switch inside one deployment.
