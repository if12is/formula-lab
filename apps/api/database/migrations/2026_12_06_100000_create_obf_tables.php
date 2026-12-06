<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-09. Open Beauty Facts products sold in Egypt and the order of the ingredients on each pack (INCI order, as the pack prints it). A SEPARATE dataset
 * for market analysis: nothing here is joined to the materials, the usage ranges or the compliance tables, and it is never a compliance source
 * (confidence L6, share-alike licence). A value the dump does not give stays null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('obf_products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40);
            $table->text('name')->nullable();
            $table->text('brand')->nullable();
            $table->text('brands_raw')->nullable();
            $table->string('category', 200)->nullable();
            $table->jsonb('categories');
            $table->jsonb('countries');
            $table->text('ingredients_text')->nullable();
            $table->unsignedSmallInteger('ingredient_count');
            $table->text('source_url');
            $table->date('source_modified_on')->nullable();
            $table->date('retrieved_at');
            $table->string('confidence', 30);
            $table->char('row_hash', 64);
            $table->foreignUuid('first_import_id')->constrained('reference_imports');
            $table->foreignUuid('last_import_id')->constrained('reference_imports');
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique('code');
            $table->index('brand');
            $table->index('category');
        });

        Schema::create('obf_product_ingredients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('obf_product_id')->constrained('obf_products')->cascadeOnDelete();
            // 1 = the first ingredient on the pack (the largest share, by labelling rule), in the order the dump lists them.
            $table->unsignedSmallInteger('position');
            $table->text('name');
            // The dump's own ingredient identifier (for example "en:aqua"), when it has one.
            $table->string('tag', 200)->nullable();
            $table->timestamps();

            $table->unique(['obf_product_id', 'position']);
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('obf_product_ingredients');
        Schema::dropIfExists('obf_products');
    }
};
