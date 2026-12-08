<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * H-06 / H-07 (on S-12): the fill spec of one SKU on its packaging BOM: the nominal volume, the overfill % and the headspace % (typed by
 * the user or taken from the formula, no default and no built-in minimum fill rule, which is N-11) and the MEASURED product density with
 * the source and confidence of the measurement. Every figure may stay empty: the engine then names the gap, never a zero. A density
 * is a sourced fact, so the table refuses one without its source and confidence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packaging_boms', function (Blueprint $table) {
            $table->decimal('fill_nominal_ml', 14, 4)->nullable()->after('cartons_per_pallet');
            $table->decimal('fill_overfill_pct', 9, 6)->nullable()->after('fill_nominal_ml');
            $table->decimal('fill_headspace_pct', 9, 6)->nullable()->after('fill_overfill_pct');
            $table->decimal('product_density_g_ml', 10, 6)->nullable()->after('fill_headspace_pct');
            $table->foreignUuid('density_source_id')->nullable()->after('product_density_g_ml')->constrained('sources');
            $table->string('density_confidence', 30)->nullable()->after('density_source_id');
        });

        DB::statement('alter table packaging_boms add constraint packaging_boms_fill_check check (
            (fill_nominal_ml is null or fill_nominal_ml > 0)
            and (fill_overfill_pct is null or fill_overfill_pct >= 0)
            and (fill_headspace_pct is null or (fill_headspace_pct >= 0 and fill_headspace_pct <= 100))
            and (product_density_g_ml is null or product_density_g_ml > 0)
            and (product_density_g_ml is null or (density_source_id is not null and density_confidence is not null))
            and (product_density_g_ml is not null or (density_source_id is null and density_confidence is null))
        )');
        DB::statement("alter table packaging_boms add constraint packaging_boms_density_confidence_check check (density_confidence is null or density_confidence in ('L1_coa_batch','L2_supplier_tds','L3_standard','L4_regulatory_db','L5_reference','L6_community','L7_estimate'))");
    }

    public function down(): void
    {
        DB::statement('alter table packaging_boms drop constraint if exists packaging_boms_density_confidence_check');
        DB::statement('alter table packaging_boms drop constraint if exists packaging_boms_fill_check');
        Schema::table('packaging_boms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('density_source_id');
            $table->dropColumn(['fill_nominal_ml', 'fill_overfill_pct', 'fill_headspace_pct', 'product_density_g_ml', 'density_confidence']);
        });
    }
};
