<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Q-06. The actual cost of a CLOSED production batch from actual purchase prices, against the calculated cost: one row per run of the engine
     * (`batchActualCost`), append-only, so a re-run when new purchases arrive is a new row and the older figure stays on record. A row keeps the
     * engine's whole report (lines with the price source each was costed from, totals, variance, gaps), the exact input it was run on (so the
     * figure can be reproduced), both hashes, and the settings in force (window, quote fallback, threshold). The columns next to the report are the
     * figures the list filters and sorts by.
     */
    public function up(): void
    {
        Schema::create('production_batch_cost_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('production_batch_id')->constrained('production_batches');
            $table->foreignUuid('formula_id')->constrained('formulas');
            $table->foreignUuid('formula_version_id')->constrained('formula_versions');
            $table->date('production_date');
            $table->date('window_from')->nullable();
            $table->date('window_to');
            $table->boolean('allow_quote_fallback');
            $table->exactDecimal('threshold_pct')->nullable();
            $table->boolean('has_gaps');
            $table->exactDecimal('total_cost')->nullable();
            $table->exactDecimal('per_unit_cost')->nullable();
            $table->exactDecimal('calculated_unit_cost')->nullable();
            $table->exactDecimal('variance_amount')->nullable();
            $table->exactDecimal('variance_pct')->nullable();
            $table->string('variance_direction', 10)->nullable();
            $table->string('verdict', 10)->nullable();
            $table->jsonb('input');
            $table->jsonb('report');
            $table->jsonb('context');
            $table->string('input_hash', 64);
            $table->string('output_hash', 64);
            $table->string('engine_version', 20);
            $table->foreignId('computed_by')->nullable()->constrained('users');
            $table->timestampTz('computed_at')->useCurrent();

            $table->index(['production_batch_id', 'computed_at']);
            $table->index(['formula_id', 'production_date']);
        });

        DB::statement("alter table production_batch_cost_snapshots add constraint production_batch_cost_snapshots_direction_check check (variance_direction is null or variance_direction in ('over','under','equal'))");
        DB::statement("alter table production_batch_cost_snapshots add constraint production_batch_cost_snapshots_verdict_check check (verdict is null or verdict in ('within','exceeds','none'))");
        // A figure exists only for a complete run: a run with gaps carries no total (never a zero).
        DB::statement('alter table production_batch_cost_snapshots add constraint production_batch_cost_snapshots_gaps_check check (has_gaps or total_cost is not null)');
        DB::statement('alter table production_batch_cost_snapshots add constraint production_batch_cost_snapshots_no_total_check check (not has_gaps or (total_cost is null and per_unit_cost is null and variance_amount is null))');

        DB::unprepared('create trigger production_batch_cost_snapshots_append_only before update or delete on production_batch_cost_snapshots for each row execute function fl_reject_modification()');
        DB::unprepared('create trigger production_batch_cost_snapshots_no_truncate before truncate on production_batch_cost_snapshots for each statement execute function fl_reject_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('production_batch_cost_snapshots');
    }
};
