<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| U-04: the append-only trails that hold tenant data get their own tenant_id, so a tenant reads only its own (App\Concerns\BelongsToTenantTrail).
|
|   audit_log, user_access_events, terms_acceptances, assistant_consent_events, assistant_disclosures, data_qa_decisions   tenant_id NOT NULL.
|
| Safe on a populated database: the column is added nullable, every row is given its tenant, and only then does it become NOT NULL with its foreign key and index. Where the owner is
| derived from (first match wins):
|   audit_log                the row the entry is about (a table with its own tenant_id), then the account that made the change, then the Default tenant
|   user_access_events       the account the event is about
|   terms_acceptances, assistant_consent_events, assistant_disclosures   the account named in the row, then the Default tenant (a visitor with no account is the install's)
|   data_qa_decisions        the account that decided, then the material the finding is about, then the Default tenant
| The tables are append-only (a trigger rejects UPDATE/DELETE/TRUNCATE), so the backfill pauses their own triggers for the backfill only, inside this transaction, and the
| migration refuses (and rolls back) when any of them is not enabled again afterwards. A decision on a finding is now unique per tenant, not per install (a finding of the shared
| catalogue is reviewed by each tenant on its own).
|
| down() drops the columns; the unique index on the fingerprint is restored (it fails if two tenants decided one finding, which is the data this migration made possible).
*/
return new class extends Migration
{
    private const TABLES = ['audit_log', 'user_access_events', 'terms_acceptances', 'assistant_consent_events', 'assistant_disclosures', 'data_qa_decisions'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} add column tenant_id uuid null");
        }

        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} disable trigger user");
        }

        $this->backfillAuditLog();
        $this->fromUser('user_access_events', 'user_id');
        $this->fromUser('terms_acceptances', 'user_id');
        $this->fromUser('assistant_consent_events', 'user_id');
        $this->fromUser('assistant_disclosures', 'user_id');
        $this->fromUser('data_qa_decisions', 'user_id');
        DB::statement('update data_qa_decisions d set tenant_id = m.tenant_id from trade_materials m where d.tenant_id is null and m.id = d.trade_material_id and m.tenant_id is not null');
        $this->toDefaultTenant();

        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} enable trigger user");
        }
        $this->assertTriggersEnabled();

        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} alter column tenant_id set not null");
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->foreign('tenant_id')->references('id')->on('tenants');
            });
        }
        Schema::table('audit_log', fn (Blueprint $table) => $table->index(['tenant_id', 'table_name', 'record_id']));
        foreach (array_diff(self::TABLES, ['audit_log']) as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index('tenant_id'));
        }

        DB::statement('drop index data_qa_decisions_one_per_finding');
        DB::statement('create unique index data_qa_decisions_one_per_finding on data_qa_decisions (tenant_id, fingerprint)');
    }

    public function down(): void
    {
        DB::statement('drop index if exists data_qa_decisions_one_per_finding');
        DB::statement('create unique index data_qa_decisions_one_per_finding on data_qa_decisions (fingerprint)');

        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropConstrainedForeignId('tenant_id'));
        }
    }

    /** The tenant of the row an entry is about, for every table that has its own tenant_id and an id; then the account that made the change. */
    private function backfillAuditLog(): void
    {
        $tables = DB::select(<<<'SQL'
select t.table_name from information_schema.columns t
join information_schema.columns k on k.table_schema = t.table_schema and k.table_name = t.table_name and k.column_name = 'id'
where t.table_schema = current_schema() and t.column_name = 'tenant_id' and t.table_name <> 'audit_log'
order by t.table_name
SQL);
        foreach ($tables as $row) {
            $name = $row->table_name;
            DB::update("update audit_log a set tenant_id = r.tenant_id from \"{$name}\" r where a.tenant_id is null and a.table_name = ? and r.tenant_id is not null and r.id::text = a.record_id", [$name]);
        }
        $this->fromUser('audit_log', 'actor_id');
    }

    private function fromUser(string $table, string $column): void
    {
        DB::statement("update {$table} x set tenant_id = u.tenant_id from users u where x.tenant_id is null and u.id = x.{$column}");
    }

    /** What still has no owner is the install's own: the Default tenant (created when the install has none yet and there is something to give it to). */
    private function toDefaultTenant(): void
    {
        $unowned = false;
        foreach (self::TABLES as $table) {
            $unowned = $unowned || DB::table($table)->whereNull('tenant_id')->exists();
        }
        if (! $unowned) {
            return;
        }

        $name = (string) config('formula.default_tenant_name');
        $tenantId = DB::table('tenants')->where('name', $name)->value('id');
        if ($tenantId === null) {
            $tenantId = (string) Str::uuid();
            DB::table('tenants')->insert(['id' => $tenantId, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (self::TABLES as $table) {
            DB::table($table)->whereNull('tenant_id')->update(['tenant_id' => $tenantId]);
        }
    }

    /** The append-only guards must be back on: a migration that leaves one disabled would silently make a trail editable. */
    private function assertTriggersEnabled(): void
    {
        $off = DB::select(
            "select c.relname, g.tgname from pg_trigger g join pg_class c on c.oid = g.tgrelid where not g.tgisinternal and g.tgenabled <> 'O' and c.relname in ('".implode("','", self::TABLES)."')"
        );
        if ($off !== []) {
            throw new RuntimeException('The append-only trigger '.$off[0]->tgname.' of '.$off[0]->relname.' is not enabled again; the migration is rolled back.');
        }
    }
};
