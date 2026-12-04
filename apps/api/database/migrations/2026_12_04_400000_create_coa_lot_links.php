<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * S-11 follow-up. Sanad's purchase-line `batch_number` is generated at receipt (an internal id), NOT the supplier's lot, so it is never matched to
     * a certificate's lot. What the mirror may carry instead is the supplier's own lot (`supplier_lot_no`, contract request S8): null until Sanad sends
     * it. A certificate is tied to an intake line either by that lot (a PROBABLE match, never verified by the system) or by a person (this table).
     *
     * `coa_lot_links` is append-only: a person's decision (who, when, why) is never edited or erased; a later link for the same line
     * supersedes the earlier one (the newest is the one in force, the history stays). `expected_lot_no` on a certificate is the lot the person
     * expected when uploading it from an intake line: informational, never used to match.
     */
    public function up(): void
    {
        Schema::table('sanad_purchase_lines', function (Blueprint $table) {
            $table->string('supplier_lot_no', 100)->nullable();
        });

        Schema::table('coa_extractions', function (Blueprint $table) {
            $table->string('expected_lot_no', 100)->nullable();
        });

        Schema::create('coa_lot_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            // The cached Sanad purchase line (a plain uuid: the cache rewrites its rows, so a foreign key would block a sync).
            $table->uuid('sanad_purchase_line_uuid');
            $table->foreignUuid('coa_extraction_id')->constrained('coa_extractions');
            $table->foreignId('linked_by')->nullable()->constrained('users');
            $table->timestampTz('linked_at');
            $table->text('reason');

            $table->index(['sanad_purchase_line_uuid', 'linked_at']);
            $table->index('coa_extraction_id');
        });

        DB::statement('alter table coa_lot_links add constraint coa_lot_links_reason_check check (length(btrim(reason)) > 0)');
        DB::unprepared('create trigger coa_lot_links_append_only before update or delete on coa_lot_links for each row execute function fl_reject_modification()');
        DB::unprepared('create trigger coa_lot_links_no_truncate before truncate on coa_lot_links for each statement execute function fl_reject_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('coa_lot_links');
        Schema::table('coa_extractions', function (Blueprint $table) {
            $table->dropColumn('expected_lot_no');
        });
        Schema::table('sanad_purchase_lines', function (Blueprint $table) {
            $table->dropColumn('supplier_lot_no');
        });
    }
};
