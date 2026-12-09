<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F-12. The signed report of a CLOSED production batch: the engine's document (formula lines with masses, material and unit cost, the data
     * version and the engine version it was computed with, every source) and the exact request it was built from, so anyone can re-compute the
     * report hash. Append-only: reissuing after a price or density changed is a new row, the earlier signed document stays on record. The same
     * report (same hash) on the same batch is never stored twice.
     */
    public function up(): void
    {
        Schema::create('batch_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('production_batch_id')->constrained('production_batches');
            $table->foreignUuid('formula_id')->constrained('formulas');
            $table->foreignUuid('formula_version_id')->constrained('formula_versions');
            $table->string('report_hash', 64);
            $table->string('input_hash', 64);
            $table->string('output_hash', 64);
            $table->string('engine_version', 20);
            $table->string('dataset_version', 64);
            $table->boolean('draft');
            $table->jsonb('request');
            $table->jsonb('report');
            $table->foreignId('issued_by')->nullable()->constrained('users');
            $table->timestampTz('issued_at')->useCurrent();

            $table->unique(['production_batch_id', 'report_hash']);
            $table->index('report_hash');
            $table->index(['formula_id', 'issued_at']);
        });

        DB::unprepared('create trigger batch_reports_append_only before update or delete on batch_reports for each row execute function fl_reject_modification()');
        DB::unprepared('create trigger batch_reports_no_truncate before truncate on batch_reports for each statement execute function fl_reject_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_reports');
    }
};
