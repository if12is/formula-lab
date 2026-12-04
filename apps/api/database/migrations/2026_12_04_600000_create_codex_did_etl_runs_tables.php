<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-02 / E-05 / E-11 / V-03. Two datasets that are extracted by hand from a standard's tables (Codex CXS 210/211, the DID list) and
 * stored with source URL, page, retrieval date, version and confidence; the quality report column of every import; and etl_runs, the
 * append-only history of every scheduled or manual `etl:*` run. A value the source does not give (or the extraction could not read) stays null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reference_imports', function (Blueprint $table) {
            $table->jsonb('quality')->nullable();
        });

        Schema::create('codex_oil_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('standard', 12);
            $table->string('oil_key', 80);
            $table->text('oil_name');
            // sap, density, iodine, or fa:<code> for one fatty acid of the GLC profile.
            $table->string('property', 40);
            $table->string('unit', 60)->nullable();
            $table->text('condition_note')->nullable();
            $table->exactDecimal('min_value')->nullable();
            $table->exactDecimal('max_value')->nullable();
            $table->text('raw_text')->nullable();
            $table->text('source_url');
            $table->string('source_page', 40);
            $table->string('document_version')->nullable();
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->string('extracted_by')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->date('reviewed_on')->nullable();
            $table->string('review_status', 20);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['standard', 'oil_key', 'property']);
            $table->index('review_status');
        });

        Schema::create('did_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('did_number', 40);
            $table->text('name');
            $table->text('cas_raw')->nullable();
            $table->jsonb('cas_numbers');
            $table->text('ec_raw')->nullable();
            // code => {label, value (decimal text or null), raw, unit, page}
            $table->jsonb('parameters');
            $table->text('source_url');
            $table->string('document_version')->nullable();
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->string('extracted_by')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->date('reviewed_on')->nullable();
            $table->string('review_status', 20);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique('did_number');
            $table->index('cas_raw');
        });

        Schema::create('etl_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('job', 40);
            $table->string('trigger', 12);
            $table->string('status', 12);
            $table->text('failure_reason')->nullable();
            $table->jsonb('summary')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at');
            $table->unsignedBigInteger('duration_ms');

            $table->index(['job', 'started_at']);
        });

        DB::unprepared('create trigger etl_runs_append_only before update or delete on etl_runs for each row execute function fl_reject_modification()');
        DB::unprepared('create trigger etl_runs_no_truncate before truncate on etl_runs for each statement execute function fl_reject_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('etl_runs');
        Schema::dropIfExists('did_entries');
        Schema::dropIfExists('codex_oil_values');
        Schema::table('reference_imports', function (Blueprint $table) {
            $table->dropColumn('quality');
        });
    }
};
