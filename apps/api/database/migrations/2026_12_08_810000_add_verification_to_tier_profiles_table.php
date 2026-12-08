<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** J-02: who checked the profile's figures: nobody yet (`pending`, also after a person edits it), Claude (`self_reviewed`, owner decision 2026-12-07) or a signer (`verified`). */
    public function up(): void
    {
        Schema::table('tier_profiles', function (Blueprint $table) {
            $table->string('verification', 20)->default('pending')->after('source_id');
        });

        DB::statement("alter table tier_profiles add constraint tier_profiles_verification_check check (verification in ('pending','self_reviewed','verified'))");
    }

    public function down(): void
    {
        Schema::table('tier_profiles', function (Blueprint $table) {
            $table->dropColumn('verification');
        });
    }
};
