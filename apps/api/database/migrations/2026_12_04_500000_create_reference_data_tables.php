<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-01 / E-07 / E-13: regulatory reference data read from CosIng and IFRA by the `etl:*` commands. Every row carries where it
 * was read (url, retrieval date, document version) and its confidence; a row that disappears from a later file is marked removed,
 * never deleted. Values the file does not state stay null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('dataset', 40);
            $table->text('source_url');
            $table->date('retrieved_at');
            $table->string('document_version')->nullable();
            $table->string('file_name');
            $table->char('file_sha256', 64);
            $table->unsignedBigInteger('file_bytes');
            $table->string('stored_path')->nullable();
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_new')->default(0);
            $table->unsignedInteger('rows_changed')->default(0);
            $table->unsignedInteger('rows_removed')->default(0);
            $table->unsignedInteger('rows_unchanged')->default(0);
            $table->jsonb('gaps');
            $table->jsonb('report');
            $table->text('licence_note')->nullable();
            $table->timestamps();

            $table->index(['dataset', 'created_at']);
            $table->index(['dataset', 'file_sha256']);
        });

        Schema::create('cosing_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('annex', 4);
            $table->string('ref_number', 20);
            $table->string('entry_key', 80);
            $table->text('chemical_name');
            // Annex IV: the colour index / INCI column; the other annexes: "Name of Common Ingredients Glossary".
            $table->text('inci_name')->nullable();
            $table->text('cas_raw')->nullable();
            $table->jsonb('cas_numbers');
            $table->text('ec_raw')->nullable();
            $table->string('colour')->nullable();
            $table->text('product_type')->nullable();
            $table->text('max_concentration_raw')->nullable();
            // Only a plain "<number> %" is read as a number; anything conditional stays null here and is kept whole in the raw text.
            $table->exactDecimal('max_percent')->nullable();
            $table->text('other')->nullable();
            $table->text('conditions')->nullable();
            $table->text('regulation')->nullable();
            $table->text('other_regulations')->nullable();
            $table->text('sccs_opinions')->nullable();
            $table->text('iupac_name')->nullable();
            $table->text('identified_ingredients')->nullable();
            $table->string('cmr')->nullable();
            $table->date('updated_on')->nullable();
            $table->string('document_version')->nullable();
            $table->text('source_url');
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['annex', 'entry_key']);
            $table->index('cas_raw');
            $table->index(['annex', 'ref_number']);
        });

        Schema::create('ifra_standards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('standard_key', 20)->unique();
            $table->text('name');
            $table->jsonb('cas_numbers');
            // The same numbers as one searchable text (a jsonb column cannot be searched with ILIKE).
            $table->text('cas_text')->nullable();
            $table->text('cas_comment')->nullable();
            $table->text('synonyms')->nullable();
            $table->string('type_raw', 80)->nullable();
            $table->jsonb('types');
            $table->unsignedSmallInteger('amendment')->nullable();
            $table->string('previous_publication_years')->nullable();
            $table->string('last_publication_year', 10)->nullable();
            $table->string('implementation_existing')->nullable();
            $table->string('implementation_new')->nullable();
            $table->text('intrinsic_property')->nullable();
            $table->text('flavour_note')->nullable();
            $table->text('prohibition_notes')->nullable();
            $table->text('phototoxicity_note')->nullable();
            $table->text('restriction_notes')->nullable();
            $table->text('specification_notes')->nullable();
            $table->text('contributions_other_sources')->nullable();
            $table->text('contributions_notes')->nullable();
            $table->text('standard_url');
            $table->text('overview_url');
            $table->string('document_version')->nullable();
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ifra_standard_limits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ifra_standard_id')->constrained('ifra_standards')->cascadeOnDelete();
            $table->string('category_code', 4);
            $table->string('kind', 20);
            $table->exactDecimal('limit_percent')->nullable();
            $table->string('raw_text', 120)->nullable();
            $table->timestamps();

            $table->unique(['ifra_standard_id', 'category_code']);
            $table->index('category_code');
        });

        Schema::create('ifra_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 4)->unique();
            $table->string('group_code', 2);
            $table->unsignedSmallInteger('position');
            // The guidance's wording for the category's group (e.g. "Leave on products generally applied to lips"); a subcategory carries its group's.
            $table->text('description')->nullable();
            $table->text('source_url');
            $table->date('retrieved_at');
            $table->string('document_version')->nullable();
            $table->string('confidence', 30);
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ifra_product_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('category_code', 4);
            $table->text('product_type');
            $table->char('product_type_hash', 40)->unique();
            $table->text('source_url');
            $table->date('retrieved_at');
            $table->string('document_version')->nullable();
            $table->string('confidence', 30);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->index('category_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ifra_product_types');
        Schema::dropIfExists('ifra_categories');
        Schema::dropIfExists('ifra_standard_limits');
        Schema::dropIfExists('ifra_standards');
        Schema::dropIfExists('cosing_entries');
        Schema::dropIfExists('reference_imports');
    }
};
