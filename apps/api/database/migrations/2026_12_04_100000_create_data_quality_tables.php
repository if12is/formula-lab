<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * X-01. A data-quality snapshot (`data_quality_runs`) is the record of one pass over what real calculations used: every value a cost report,
     * a compliance check, an optimizer-made formula version or a batch actual cost read, one row each in `data_quality_uses` with the confidence
     * level it carried (or none: `unknown`), or the value it needed and did not find (`missing`). The shares are counted from these rows by SQL
     * and worked out by the engine, so a figure on the dashboard can always be opened down to the offending values and the link to fix each.
     * Both tables are append-only: the next snapshot is a new run, so the history of the shares stays on record.
     */
    public function up(): void
    {
        Schema::create('data_quality_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->timestampTz('taken_at');
            $table->foreignId('taken_by')->nullable()->constrained('users');
            $table->string('engine_version', 20);
            $table->string('input_hash', 64);
            $table->unsignedInteger('uses_count');
            $table->unsignedInteger('formulas_count');
            $table->jsonb('report');
            $table->index(['tenant_id', 'taken_at']);
        });

        Schema::create('data_quality_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('run_id')->constrained('data_quality_runs');
            $table->string('calc', 30);
            $table->string('family');
            $table->foreignUuid('formula_id')->nullable()->constrained('formulas');
            $table->string('subject_label');
            $table->string('value_kind', 30);
            $table->string('entity_label')->nullable();
            $table->string('property')->nullable();
            $table->string('source_title')->nullable();
            $table->string('confidence', 30)->nullable();
            $table->string('status', 10);
            $table->string('reason')->nullable();
            $table->string('fix_url')->nullable();
            $table->index(['run_id', 'family', 'calc']);
            $table->index(['run_id', 'confidence']);
            $table->index(['run_id', 'status']);
        });

        DB::statement("alter table data_quality_uses add constraint data_quality_uses_calc_check check (calc in ('cost_report','compliance','formula_version','batch_actual_cost'))");
        DB::statement("alter table data_quality_uses add constraint data_quality_uses_status_check check (status in ('known','unknown','missing'))");
        DB::statement("alter table data_quality_uses add constraint data_quality_uses_confidence_check check (confidence is null or confidence in ('L1_coa_batch','L2_supplier_tds','L3_standard','L4_regulatory_db','L5_reference','L6_community','L7_estimate'))");
        // A known value names its level; an unknown or missing one has none (never a guessed level); a missing value says why.
        DB::statement("alter table data_quality_uses add constraint data_quality_uses_status_confidence_check check ((status = 'known') = (confidence is not null) and (status <> 'missing' or reason is not null))");

        foreach (['data_quality_runs', 'data_quality_uses'] as $name) {
            DB::unprepared("create trigger {$name}_append_only before update or delete on {$name} for each row execute function fl_reject_modification()");
            DB::unprepared("create trigger {$name}_no_truncate before truncate on {$name} for each statement execute function fl_reject_modification()");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('data_quality_uses');
        Schema::dropIfExists('data_quality_runs');
    }
};
