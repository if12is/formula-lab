<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * X-02 / X-03: the watch over the pages where Egyptian / WTO TBT notices and the CosIng / IFRA amendments are announced. `reference_watch_checks` is the append-only log of
 * every look at a source (when, what came back, a fingerprint of the part we compare, what differs from the previous look, or why it could not be read); it never changes
 * a reference table. `reference_watch_acknowledgements` records the person who read a flagged change (who, when, a note), once per change; also append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_watch_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('source_key', 40);
            $table->text('source_url')->nullable();
            $table->string('trigger', 12);
            $table->string('outcome', 16);
            $table->string('confidence', 30)->nullable();
            $table->timestampTz('checked_at');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('content_hash', 64)->nullable();
            $table->string('previous_hash', 64)->nullable();
            $table->jsonb('summary')->nullable();
            $table->text('error')->nullable();
            // A check made from a file on disk (a test fixture), not from the publisher's page: never to be read as a real observation.
            $table->boolean('synthetic')->default(false);

            $table->index(['source_key', 'checked_at']);
        });

        Schema::create('reference_watch_acknowledgements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('reference_watch_check_id')->unique()->constrained('reference_watch_checks');
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestampTz('acknowledged_at');
            $table->text('note')->nullable();
        });

        foreach (['reference_watch_checks', 'reference_watch_acknowledgements'] as $name) {
            DB::unprepared("create trigger {$name}_append_only before update or delete on {$name} for each row execute function fl_reject_modification()");
            DB::unprepared("create trigger {$name}_no_truncate before truncate on {$name} for each statement execute function fl_reject_modification()");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_watch_acknowledgements');
        Schema::dropIfExists('reference_watch_checks');
    }
};
