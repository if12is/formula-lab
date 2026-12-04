<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P-12. A supplier invoice or bill of lading read by the model: the stored file (and its SHA-256), the DRAFT the model proposed (header, material
     * lines and charges, every field with the line it was quoted from) and the names of the fields it could not give (`missing`). The events say
     * where it stands. Neither table is ever updated or deleted: the status is the latest event (extracted -> confirmed | rejected) and what a person
     * confirmed (with their edits) is in the confirming event, next to the shipment it created. Until then nothing is in the shipments tables, so no
     * cost can be computed from a reading that nobody confirmed.
     */
    public function up(): void
    {
        Schema::create('shipping_document_extractions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignId('uploaded_by')->nullable()->constrained('users');
            $table->string('file_path', 500);
            $table->string('file_name', 255);
            $table->string('file_mime', 100);
            $table->unsignedInteger('file_size');
            $table->string('file_sha256', 64);
            $table->string('document_kind', 20);
            // Whether the server could read the document's text to check the reading: 'verified' | 'unverified' (a scan or an image).
            $table->string('text_check', 12);
            $table->string('model', 100);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            // The checked draft: { header, lines, charges }, each field { value, asPrinted, quote, page, readingConfidence, issues }.
            $table->jsonb('draft');
            // [{ property, reason }]: every field the document did not give or the checks emptied. Never a zero.
            $table->jsonb('missing');
            // The model's answer exactly as received, for audit.
            $table->jsonb('raw_answer');
            $table->timestampTz('created_at');

            $table->index('file_sha256');
            $table->index('created_at');
        });

        Schema::create('shipping_document_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('shipping_document_extraction_id')->constrained('shipping_document_extractions');
            $table->string('status', 12);
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestampTz('occurred_at');
            $table->text('reason')->nullable();
            // On confirmation: what the person decided per row, and the shipment created (a plain uuid: a shipment may be deleted later, the record stays).
            $table->jsonb('decisions')->nullable();
            $table->uuid('shipment_id')->nullable();

            $table->index(['shipping_document_extraction_id', 'id'], 'shipping_document_events_extraction_index');
        });

        DB::statement("alter table shipping_document_extractions add constraint shipping_document_extractions_kind_check check (document_kind in ('commercial_invoice','bill_of_lading','other'))");
        DB::statement("alter table shipping_document_events add constraint shipping_document_events_status_check check (status in ('extracted','confirmed','rejected'))");
        // A reading is decided once: at most one final event, and exactly one `extracted` event opens it.
        DB::statement("create unique index shipping_document_events_one_final on shipping_document_events (shipping_document_extraction_id) where status in ('confirmed','rejected')");
        DB::statement("create unique index shipping_document_events_one_opening on shipping_document_events (shipping_document_extraction_id) where status = 'extracted'");

        foreach (['shipping_document_extractions', 'shipping_document_events'] as $table) {
            DB::unprepared("create trigger {$table}_append_only before update or delete on {$table} for each row execute function fl_reject_modification()");
            DB::unprepared("create trigger {$table}_no_truncate before truncate on {$table} for each statement execute function fl_reject_modification()");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_document_events');
        Schema::dropIfExists('shipping_document_extractions');
    }
};
