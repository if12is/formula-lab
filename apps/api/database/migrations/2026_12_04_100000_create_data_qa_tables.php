<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P-06. `data_qa_findings` is the engine's latest detection written down so the review screen can filter, sort and page it: it is derived and
     * rewritten by every scan (a finding the data no longer shows is stamped `resolved_at`), never a record of a decision. `data_qa_decisions` is the
     * record: one row per accept or reject (who, when, why, what the finding was and what was applied), never updated or deleted.
     */
    public function up(): void
    {
        Schema::create('data_qa_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants');
            $table->foreignUuid('trade_material_id')->constrained('trade_materials');
            $table->string('check', 40);
            $table->string('severity', 10);
            $table->string('property', 50)->nullable();
            $table->string('fingerprint', 64)->unique();
            $table->jsonb('facts');
            $table->jsonb('refs');
            $table->jsonb('fix')->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('resolved_at')->nullable();

            $table->index(['trade_material_id', 'resolved_at']);
        });

        Schema::create('data_qa_decisions', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 64);
            $table->foreignUuid('trade_material_id')->constrained('trade_materials');
            $table->string('check', 40);
            $table->string('decision', 8);
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestampTz('occurred_at');
            $table->text('reason');
            // The finding as it was when decided (facts, refs, proposed fix), and what was done to the data: null when nothing was applied.
            $table->jsonb('snapshot');
            $table->jsonb('applied')->nullable();

            $table->index(['fingerprint', 'id']);
        });

        DB::statement("alter table data_qa_decisions add constraint data_qa_decisions_decision_check check (decision in ('accept','reject'))");
        // A finding (a fingerprint) is decided once: a changed value is a new fingerprint, so a new finding.
        DB::statement('create unique index data_qa_decisions_one_per_finding on data_qa_decisions (fingerprint)');
        DB::unprepared('create trigger data_qa_decisions_append_only before update or delete on data_qa_decisions for each row execute function fl_reject_modification()');
        DB::unprepared('create trigger data_qa_decisions_no_truncate before truncate on data_qa_decisions for each statement execute function fl_reject_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('data_qa_decisions');
        Schema::dropIfExists('data_qa_findings');
    }
};
