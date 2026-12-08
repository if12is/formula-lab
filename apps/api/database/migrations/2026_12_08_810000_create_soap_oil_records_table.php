<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-08. The open oil database of soapformulator.com (ODbL): for each oil, fat, butter, wax or fatty acid its saponification value (mg KOH/g), iodine value
 * and fatty-acid profile, each record naming its primary document. A reference dataset beside the Codex ranges (never merged into them), confidence L6:
 * the publisher's own reading of other documents. A range or value is stored exactly as the file prints it; a value it leaves out is null. The comparison
 * with the Codex ranges is computed from these rows and the codex_oil_values rows (nothing about it is stored), so it is always current.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('soap_oil_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The publisher's own identifier ("coconut-oil"); the same lowercase-hyphen form as the oil_key of the Codex template, so the two meet on it.
            $table->string('oil_key', 80);
            $table->text('name');
            $table->string('category', 20);
            $table->text('inci')->nullable();
            $table->jsonb('aliases')->default(new Expression("'[]'::jsonb"));
            $table->jsonb('cas')->default(new Expression("'[]'::jsonb"));
            // Saponification value, mg KOH per g of fat: the range the record prints (min/max) and the single value it prints (typical).
            $table->exactDecimal('sap_min')->nullable();
            $table->exactDecimal('sap_typical')->nullable();
            $table->exactDecimal('sap_max')->nullable();
            $table->exactDecimal('iodine_min')->nullable();
            $table->exactDecimal('iodine_typical')->nullable();
            $table->exactDecimal('iodine_max')->nullable();
            // {"lauric": {"min": "45.1", "max": "53.2", "typical": null}, ...}: the publisher's acid names, values as printed (% of total fatty acids).
            $table->jsonb('fatty_acids')->default(new Expression("'{}'::jsonb"));
            // The publisher's own cautions, verbatim: a disputed value, and why a record is kept as reference but left out of the soap calculator.
            $table->text('disputed_note')->nullable();
            $table->text('not_for_soap_note')->nullable();
            // The primary document the record cites (its publisher, title, address and the year of the document).
            $table->text('primary_publisher');
            $table->text('primary_document')->nullable();
            $table->text('primary_url')->nullable();
            $table->string('primary_date', 20)->nullable();
            $table->boolean('primary_is_codex');
            $table->text('source_url');
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique('oil_key');
            $table->index('category');
            $table->index('primary_is_codex');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('soap_oil_records');
    }
};
