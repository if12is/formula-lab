<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-03: the frame formulations of the UK Submit Cosmetic Product Notification service (OPSS): for a cosmetic product category, a list of ingredient
 * classes with a maximum concentration. One row per (formulation, ingredient class), written only by `etl:frame-formulations`; each row keeps the
 * page it was read from, the day it was read, the maximum exactly as printed and the basis as the page's column header states it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('frame_formulation_limits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('category_code', 10);
            $table->text('category_name');
            $table->string('formulation_code', 20);
            $table->text('formulation_name');
            // As printed on the page ("1.1 - 2013").
            $table->string('formulation_number_raw', 40)->nullable();
            $table->unsignedSmallInteger('position');
            // The ingredient class as the page names it, and the "Examples: ..." line under it.
            $table->text('ingredient');
            $table->text('examples')->nullable();
            // The number when the cell is a plain decimal; the cell as printed in max_raw; the kind says how to read it (max, balance "to 100", unreadable).
            $table->string('limit_kind', 12);
            $table->exactDecimal('max_percent')->nullable();
            $table->string('max_raw', 80);
            // The column header as printed, and the basis only when that header states one ("w/w"); null when it does not.
            $table->text('max_header');
            $table->string('basis', 12)->nullable();
            $table->text('source_url');
            $table->string('document_version')->nullable();
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['formulation_code', 'ingredient']);
            $table->index('category_code');
            $table->index('limit_kind');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frame_formulation_limits');
    }
};
