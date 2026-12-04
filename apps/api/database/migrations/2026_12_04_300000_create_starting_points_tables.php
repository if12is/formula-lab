<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SP-1: sourced starting points. A range is what a source says about one role (and, where it names one, one material class) of a
     * product family: a minimum, a typical share and a maximum, each null when the source does not state it. A starting formula is
     * a full formula a source published. Both keep the source, where in it, the words the numbers were read from, and an L1-L6
     * confidence (never an estimate). They are suggestions: nothing here is enforced, approved or verified; the formula a person
     * starts from one is an ordinary draft that links back to it.
     */
    public function up(): void
    {
        Schema::create('starting_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_family_id')->constrained('product_families');
            $table->string('range_key', 120);
            $table->string('role', 40);
            $table->string('material_class')->nullable();
            $table->string('context', 40)->default('all');
            $table->string('basis', 2);
            $table->decimal('min_pct', 10, 5)->nullable();
            $table->decimal('typical_pct', 10, 5)->nullable();
            $table->decimal('max_pct', 10, 5)->nullable();
            $table->foreignUuid('source_id')->constrained('sources');
            $table->string('confidence', 30);
            $table->text('locator');
            $table->text('quote');
            $table->text('note')->nullable();
            $table->boolean('derived')->default(false);
            $table->date('retrieved_on');
            $table->timestamps();

            $table->unique(['product_family_id', 'range_key']);
            $table->index(['product_family_id', 'role']);
            $table->index('role');
        });

        DB::statement("alter table starting_points add constraint starting_points_basis_check check (basis in ('ww','vv'))");
        DB::statement("alter table starting_points add constraint starting_points_confidence_check check (confidence <> 'L7_estimate')");
        DB::statement('alter table starting_points add constraint starting_points_bound_check check (coalesce(min_pct, typical_pct, max_pct) is not null and (min_pct is null or typical_pct is null or min_pct <= typical_pct) and (typical_pct is null or max_pct is null or typical_pct <= max_pct) and (min_pct is null or max_pct is null or min_pct <= max_pct))');

        Schema::create('starting_formulas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_family_id')->constrained('product_families');
            $table->string('code', 80)->unique();
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('basis', 2);
            $table->boolean('importable')->default(false);
            $table->string('not_importable_reason', 40)->nullable();
            // [{ role, materialClass|null, percent|null, qs }] and the lines no template role covers.
            $table->jsonb('lines');
            $table->jsonb('extra_lines');
            // The engine's exact sum of the stated shares.
            $table->decimal('total_pct', 10, 5);
            $table->foreignUuid('source_id')->constrained('sources');
            $table->string('confidence', 30);
            $table->text('locator');
            $table->text('quote');
            $table->text('note')->nullable();
            $table->string('status', 20)->default('suggestion');
            $table->date('retrieved_on');
            $table->timestamps();

            $table->index('product_family_id');
        });

        DB::statement("alter table starting_formulas add constraint starting_formulas_basis_check check (basis in ('ww','vv'))");
        DB::statement("alter table starting_formulas add constraint starting_formulas_status_check check (status in ('suggestion'))");
        DB::statement("alter table starting_formulas add constraint starting_formulas_confidence_check check (confidence <> 'L7_estimate')");
        DB::statement("alter table starting_formulas add constraint starting_formulas_importable_check check (importable = false or basis = 'ww')");

        Schema::table('formulas', function (Blueprint $table) {
            $table->foreignUuid('starting_formula_id')->nullable()->after('formula_template_id')->constrained('starting_formulas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('formulas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('starting_formula_id');
        });
        Schema::dropIfExists('starting_formulas');
        Schema::dropIfExists('starting_points');
    }
};
