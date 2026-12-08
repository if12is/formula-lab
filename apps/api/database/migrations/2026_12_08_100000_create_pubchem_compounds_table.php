<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-04. What PubChem says about each base substance we look up by CAS number: the compound it identified (CID), molecular formula, molecular weight and
 * names, or that it found none / more than one. A reference table beside the substances, never silently merged into them: our own values are only
 * ever filled where empty, and a disagreement is listed in the quality report for a person to review. Confidence L3-L4 (a curated database; for a
 * mixture or polymer the structure PubChem holds is a representative one, which the status says).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pubchem_compounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('cas', 20);
            // found = exactly one compound whose synonym list names this CAS; not_found = PubChem has no compound by that name; ambiguous = several
            // compounds name the CAS (candidates listed, nothing taken); unverified = a compound answered to the number but its synonyms do not list it.
            $table->string('lookup_status', 20);
            $table->unsignedBigInteger('cid')->nullable();
            $table->string('molecular_formula', 200)->nullable();
            // PubChem prints two decimals; kept as the exact text it sent.
            $table->exactDecimal('molecular_weight')->nullable();
            $table->text('iupac_name')->nullable();
            $table->text('title')->nullable();
            $table->jsonb('candidates');
            // The Formula Lab substance this CAS belongs to, when there is one, and which of its empty fields were filled from this row.
            $table->foreignUuid('substance_id')->nullable()->constrained('substances')->nullOnDelete();
            $table->jsonb('applied_fields')->default(new Expression("'[]'::jsonb"));
            $table->text('source_url');
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique('cas');
            $table->index('lookup_status');
            $table->index('cid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pubchem_compounds');
    }
};
