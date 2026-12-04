<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * V-07: server side of the desktop sync (plan/02-specs/desktop-offline.md).
     *
     * sync_changes   the change feed behind `GET /api/sync/pull?since=`: one pointer row per write of a mirrored table, made by a trigger so that
     *                EVERY write path (services, importers, raw SQL) lands in it. An update of a column that is not mirrored also
     *                lands in it (a row with a json column cannot be compared in a WHEN clause); the version token in the pulled row shows it changed nothing. It holds no values, only (table, record, op): the row is read
     *                again when it is pulled. `txid` lets the reader skip changes of transactions that have not finished (see SyncPullService).
     * sync_entries   one row per pushed outbox entry: the idempotency record (a replay finds it and applies nothing) and the answer given.
     * sync_conflicts a base_version mismatch, with both sides, who (device) and when. Never resolved automatically.
     * sync_conflict_decisions  the person's decision on a conflict (server / local / merged by hand), with the required reason.
     * The last three are append-only (trigger).
     */
    public function up(): void
    {
        Schema::create('sync_changes', function (Blueprint $table) {
            $table->id('seq');
            // null = a row every tenant receives (shared catalogue rows) or, for a resolution, set together with device_id
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants');
            $table->string('kind', 12)->default('row');
            $table->string('table_name', 40)->nullable();
            $table->uuid('record_id')->nullable();
            $table->string('op', 8)->nullable();
            // a resolution is delivered only to the device whose push raised the conflict
            $table->string('device_id', 64)->nullable();
            $table->unsignedBigInteger('decision_id')->nullable();
            $table->timestampTz('recorded_at')->useCurrent();

            $table->index(['tenant_id', 'seq']);
        });
        DB::statement('alter table sync_changes add column txid bigint not null default ((pg_current_xact_id())::text)::bigint');
        DB::statement("alter table sync_changes add constraint sync_changes_kind_check check (kind in ('row','resolution'))");
        DB::statement("alter table sync_changes add constraint sync_changes_op_check check (op is null or op in ('upsert','delete'))");

        Schema::create('sync_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('device_id', 64);
            $table->string('table_name', 40);
            $table->uuid('record_id');
            // the idempotency key of the entry the conflict was raised on (the root of the group)
            $table->string('idempotency_key', 64);
            $table->string('reason', 40);
            $table->string('base_version', 64)->nullable();
            $table->string('server_version', 64)->nullable();
            // both sides as they were when the conflict was detected: {row, children[]} / the server's current state (null = it is not there)
            $table->jsonb('local_state');
            $table->jsonb('server_state')->nullable();
            $table->timestampTz('detected_at')->useCurrent();

            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'id']);
        });

        Schema::create('sync_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('device_id', 64);
            $table->string('idempotency_key', 64);
            $table->string('batch_key', 64)->nullable();
            $table->string('table_name', 40);
            $table->uuid('record_id');
            $table->string('op', 8);
            $table->string('base_version', 64)->nullable();
            $table->string('status', 10);
            $table->string('reason', 40)->nullable();
            $table->jsonb('reason_params')->nullable();
            // applied: the version token the record has on the server after the entry
            $table->string('server_version', 64)->nullable();
            $table->foreignId('conflict_id')->nullable()->constrained('sync_conflicts');
            $table->timestampTz('received_at')->useCurrent();

            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'device_id', 'id']);
        });

        Schema::create('sync_conflict_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_conflict_id')->constrained('sync_conflicts');
            $table->string('decision', 12);
            $table->text('reason');
            // merge only: the record the person wrote by hand
            $table->jsonb('merged_row')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestampTz('decided_at')->useCurrent();
            // what was done to the server's data (null when nothing was)
            $table->jsonb('applied')->nullable();
            $table->string('result_version', 64)->nullable();

            $table->unique('sync_conflict_id');
        });

        DB::statement("alter table sync_entries add constraint sync_entries_status_check check (status in ('applied','conflict','rejected'))");
        DB::statement("alter table sync_conflict_decisions add constraint sync_conflict_decisions_decision_check check (decision in ('keep_server','keep_local','merge'))");

        foreach (['sync_entries', 'sync_conflicts', 'sync_conflict_decisions'] as $name) {
            DB::unprepared("create trigger {$name}_append_only before update or delete on {$name} for each row execute function fl_reject_modification()");
            DB::unprepared("create trigger {$name}_no_truncate before truncate on {$name} for each statement execute function fl_reject_modification()");
        }

        $this->createFeedTriggers();
        $this->backfillFeed();
    }

    public function down(): void
    {
        foreach (['tenants', 'sources', 'trade_materials', 'prices', 'exchange_rates', 'formulas', 'formula_versions', 'formula_lines'] as $table) {
            DB::unprepared("drop trigger if exists {$table}_sync_feed_ins on {$table}");
            DB::unprepared("drop trigger if exists {$table}_sync_feed_upd on {$table}");
            DB::unprepared("drop trigger if exists {$table}_sync_feed_del on {$table}");
        }
        DB::unprepared('drop function if exists fl_record_sync_change()');
        Schema::dropIfExists('sync_conflict_decisions');
        Schema::dropIfExists('sync_entries');
        Schema::dropIfExists('sync_conflicts');
        Schema::dropIfExists('sync_changes');
    }

    /** The tenant a change belongs to is resolved here, at write time, because a deleted row can no longer be looked up. */
    private function createFeedTriggers(): void
    {
        DB::unprepared(<<<'SQL'
create or replace function fl_record_sync_change() returns trigger language plpgsql as $$
declare
    rec record;
    kind_op text;
    owner uuid := null;
begin
    if TG_OP = 'DELETE' then
        rec := OLD;
        kind_op := 'delete';
    else
        rec := NEW;
        kind_op := 'upsert';
    end if;

    if TG_TABLE_NAME = 'tenants' then
        owner := rec.id;
    elsif TG_TABLE_NAME = 'formulas' then
        owner := rec.tenant_id;
    elsif TG_TABLE_NAME = 'formula_versions' then
        select f.tenant_id into owner from formulas f where f.id = rec.formula_id;
    elsif TG_TABLE_NAME = 'formula_lines' then
        select f.tenant_id into owner from formula_versions v join formulas f on f.id = v.formula_id where v.id = rec.formula_version_id;
    else
        owner := rec.tenant_id;
    end if;

    -- a row of a formula that is already gone (a cascade) has no tenant to tell: nothing can be addressed to anyone
    if owner is null and TG_TABLE_NAME in ('formulas', 'formula_versions', 'formula_lines') then
        return null;
    end if;

    insert into sync_changes (tenant_id, kind, table_name, record_id, op) values (owner, 'row', TG_TABLE_NAME, rec.id, kind_op);
    return null;
end;
$$
SQL);

        foreach (['tenants', 'sources', 'trade_materials', 'prices', 'exchange_rates', 'formulas', 'formula_versions', 'formula_lines'] as $table) {
            DB::unprepared("create trigger {$table}_sync_feed_ins after insert on {$table} for each row execute function fl_record_sync_change()");
            DB::unprepared("create trigger {$table}_sync_feed_upd after update on {$table} for each row execute function fl_record_sync_change()");
            DB::unprepared("create trigger {$table}_sync_feed_del after delete on {$table} for each row execute function fl_record_sync_change()");
        }
    }

    /** Rows that exist before this migration get one upsert each, so `since=0` returns the whole mirrored set and a first sync needs no snapshot file. */
    private function backfillFeed(): void
    {
        DB::statement("insert into sync_changes (tenant_id, kind, table_name, record_id, op) select id, 'row', 'tenants', id, 'upsert' from tenants order by id");
        foreach (['sources', 'trade_materials', 'prices', 'exchange_rates', 'formulas'] as $table) {
            DB::statement("insert into sync_changes (tenant_id, kind, table_name, record_id, op) select tenant_id, 'row', '{$table}', id, 'upsert' from {$table} order by id");
        }
        DB::statement("insert into sync_changes (tenant_id, kind, table_name, record_id, op) select f.tenant_id, 'row', 'formula_versions', v.id, 'upsert' from formula_versions v join formulas f on f.id = v.formula_id order by v.id");
        DB::statement("insert into sync_changes (tenant_id, kind, table_name, record_id, op) select f.tenant_id, 'row', 'formula_lines', l.id, 'upsert' from formula_lines l join formula_versions v on v.id = l.formula_version_id join formulas f on f.id = v.formula_id order by l.id");
    }
};
