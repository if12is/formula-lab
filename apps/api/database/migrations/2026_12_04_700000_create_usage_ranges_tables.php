<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-06: reported usage ranges (min / median / max % w/w of a substance in a product category) computed by `etl:cpdat` from the EPA ChemExpo (CPDat)
 * bulk composition download. Only "reported" records with a stated amount are used; nothing is predicted or filled in. Every row carries where it
 * was read and its confidence; a group that disappears from a later file is marked removed, never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_range_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('dataset', 20);
            $table->text('source_url');
            $table->date('retrieved_at');
            $table->string('document_version')->nullable();
            $table->string('file_name');
            $table->char('file_sha256', 64);
            $table->unsignedBigInteger('file_bytes');
            $table->string('stored_path')->nullable();
            $table->unsignedBigInteger('rows_read')->default(0);
            $table->unsignedBigInteger('rows_in_scope')->default(0);
            $table->unsignedBigInteger('rows_used')->default(0);
            $table->jsonb('rows_excluded');
            $table->jsonb('filters');
            $table->unsignedInteger('groups_new')->default(0);
            $table->unsignedInteger('groups_changed')->default(0);
            $table->unsignedInteger('groups_removed')->default(0);
            $table->unsignedInteger('groups_unchanged')->default(0);
            $table->text('licence_note')->nullable();
            $table->timestamps();

            $table->index(['dataset', 'created_at']);
        });

        Schema::create('usage_ranges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // `family`: every product of the PUC product family (types included); `type`: only products of that PUC product type.
            $table->string('level', 10);
            $table->string('puc_general_category', 120);
            $table->string('puc_product_family', 120)->default('');
            $table->string('puc_product_type', 120)->default('');
            // DTXSID when the source curated one, otherwise "CAS:" and the curated CAS number.
            $table->string('substance_key', 60);
            $table->string('dtxsid', 30)->nullable();
            $table->string('cas', 30)->nullable();
            $table->text('substance_name');
            $table->unsignedInteger('n_records');
            $table->unsignedInteger('n_documents');
            $table->unsignedInteger('n_sources');
            // Percent of the product, exact decimal text (no float anywhere on the path).
            $table->exactDecimal('min_percent');
            $table->exactDecimal('median_percent');
            $table->exactDecimal('max_percent');
            $table->string('basis', 3)->default('w/w');
            $table->string('record_kind', 20)->default('reported');
            $table->text('source_url');
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('usage_range_imports');
            $table->foreignUuid('last_import_id')->constrained('usage_range_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['level', 'puc_general_category', 'puc_product_family', 'puc_product_type', 'substance_key'], 'usage_ranges_group_unique');
            $table->index('cas');
            $table->index('substance_key');
            $table->index(['puc_general_category', 'puc_product_family']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_ranges');
        Schema::dropIfExists('usage_range_imports');
    }
};
