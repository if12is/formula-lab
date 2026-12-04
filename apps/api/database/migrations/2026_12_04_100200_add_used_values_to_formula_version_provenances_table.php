<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * X-01. Which price the optimizer actually chose for each material of its answer (material, source, confidence), written once with the
     * version, so the data-quality shares can count the values a generated version was made from. Versions saved before this column existed
     * keep null: nothing is reconstructed for them.
     */
    public function up(): void
    {
        Schema::table('formula_version_provenances', function (Blueprint $table) {
            $table->jsonb('used_values')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('formula_version_provenances', function (Blueprint $table) {
            $table->dropColumn('used_values');
        });
    }
};
