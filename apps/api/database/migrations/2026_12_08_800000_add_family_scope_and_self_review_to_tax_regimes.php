<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * I-04: a regime may belong to one product family (null = every family, the owner's general decision) and its verification may be
     * `self_reviewed` (checked by Claude, accepted by the owner for now; owner decision 2026-12-07 item 2), distinct from `verified`.
     */
    public function up(): void
    {
        Schema::table('tax_regimes', function (Blueprint $table) {
            $table->foreignUuid('product_family_id')->nullable()->after('tax_type')->constrained('product_families')->cascadeOnDelete();
        });

        Schema::table('tax_regimes', function (Blueprint $table) {
            $table->dropUnique(['tax_type', 'rate_pct', 'valid_from']);
        });

        DB::statement("create unique index tax_regimes_scope_unique on tax_regimes (tax_type, rate_pct, valid_from, coalesce(product_family_id, '00000000-0000-0000-0000-000000000000'::uuid))");
        DB::statement('alter table tax_regimes drop constraint tax_regimes_verification_check');
        DB::statement("alter table tax_regimes add constraint tax_regimes_verification_check check (verification in ('pending','self_reviewed','verified'))");
    }

    public function down(): void
    {
        DB::statement("update tax_regimes set verification = 'pending' where verification = 'self_reviewed'");
        DB::statement('alter table tax_regimes drop constraint tax_regimes_verification_check');
        DB::statement("alter table tax_regimes add constraint tax_regimes_verification_check check (verification in ('pending','verified'))");
        DB::statement('drop index tax_regimes_scope_unique');

        Schema::table('tax_regimes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_family_id');
            $table->unique(['tax_type', 'rate_pct', 'valid_from']);
        });
    }
};
