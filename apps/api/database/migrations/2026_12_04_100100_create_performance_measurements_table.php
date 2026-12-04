<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * W-03. What the platform actually did, measured when it did it: the cost per kg of a formula before and after the optimizer (both from the
     * engine's cost report of the two saved versions), the waste and the yield of a closed batch (from the figures recorded on the batch), and how
     * long a batch actual-cost calculation took (read from a monotonic clock around the engine call). One row per measurement, append-only, each
     * with the source it came from (and its hash when it has one). A figure that could not be measured is a row with no value and the reason,
     * never a zero. No benchmark and no target is stored here.
     */
    public function up(): void
    {
        Schema::create('performance_measurements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('kind', 30);
            $table->foreignUuid('formula_id')->nullable()->constrained('formulas');
            $table->foreignUuid('formula_version_id')->nullable()->constrained('formula_versions');
            $table->foreignUuid('production_batch_id')->nullable()->constrained('production_batches');
            $table->exactDecimal('value')->nullable();
            $table->string('unit', 12);
            $table->string('reason')->nullable();
            $table->string('source_kind', 30);
            $table->string('source_ref', 64)->nullable();
            $table->jsonb('context');
            $table->timestampTz('measured_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users');
            $table->index(['kind', 'measured_at']);
            $table->index('formula_id');
            $table->index('production_batch_id');
        });

        DB::statement("alter table performance_measurements add constraint performance_measurements_kind_check check (kind in ('optimizer_cost_before','optimizer_cost_after','batch_waste_pct','batch_yield_pct','batch_calc_ms'))");
        DB::statement("alter table performance_measurements add constraint performance_measurements_source_check check (source_kind in ('cost_report','batch_record','monotonic_clock'))");
        DB::statement('alter table performance_measurements add constraint performance_measurements_value_check check ((value is not null or reason is not null) and (value is null or value >= 0))');
        // One before and one after per saved optimizer version, one waste and one yield per batch; a calculation time is one row per run.
        DB::statement("create unique index performance_measurements_version_unique on performance_measurements (kind, formula_version_id) where kind in ('optimizer_cost_before','optimizer_cost_after')");
        DB::statement("create unique index performance_measurements_batch_unique on performance_measurements (kind, production_batch_id) where kind in ('batch_waste_pct','batch_yield_pct')");

        DB::unprepared('create trigger performance_measurements_append_only before update or delete on performance_measurements for each row execute function fl_reject_modification()');
        DB::unprepared('create trigger performance_measurements_no_truncate before truncate on performance_measurements for each statement execute function fl_reject_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_measurements');
    }
};
