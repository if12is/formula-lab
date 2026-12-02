<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * G-06: what the read-only purchase mirror still needs (the invoice number and the line tax rate, both straight from the contract
     * section 5 payload) and where each incremental pull of Sanad left off. A cursor row is bookkeeping, not a copy of Sanad data.
     */
    public function up(): void
    {
        Schema::table('sanad_purchase_lines', function (Blueprint $table) {
            $table->string('invoice_number')->nullable();
            $table->exactDecimal('tax_rate')->nullable();
        });

        Schema::create('sanad_sync_cursors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('entity');
            // Set while a run is cut short (page limit): the next run continues from it. Null once an entity is read to the end.
            $table->text('cursor')->nullable();
            // Sanad's newest updated_at seen: the next complete run asks only for what changed since.
            $table->timestampTz('updated_since')->nullable();
            $table->timestampTz('last_synced_at')->nullable();
            $table->string('last_status')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'entity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sanad_sync_cursors');
        Schema::table('sanad_purchase_lines', function (Blueprint $table) {
            $table->dropColumn(['invoice_number', 'tax_rate']);
        });
    }
};
