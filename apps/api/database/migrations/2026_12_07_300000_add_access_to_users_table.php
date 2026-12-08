<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| U-01: accounts. The role column (added for Y-04) becomes one of the four roles; an account is disabled (never deleted: append-only records point at it)
| and remembers its last sign-in. user_access_events is the append-only trail of who created an account, changed a role, disabled it, and each sign-in.
*/
return new class extends Migration
{
    public function up(): void
    {
        // A role that is not one of the four (a Y-04 test value) carries no access: cleared before the check is added.
        DB::statement("update users set role = null where role is not null and role not in ('owner','chemist','production','accountant')");

        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('disabled_at')->nullable();
            $table->timestampTz('last_login_at')->nullable();
        });
        DB::statement("alter table users add constraint users_role_check check (role is null or role in ('owner','chemist','production','accountant'))");

        Schema::create('user_access_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('event', 30);
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestampTz('occurred_at')->useCurrent();

            $table->index(['user_id', 'occurred_at']);
        });
        DB::statement("alter table user_access_events add constraint user_access_events_event_check check (event in ('created','signed_in','role_changed','disabled','enabled','password_changed'))");

        DB::unprepared('create trigger user_access_events_append_only before update or delete on user_access_events for each row execute function fl_reject_modification()');
        DB::unprepared('create trigger user_access_events_no_truncate before truncate on user_access_events for each statement execute function fl_reject_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('user_access_events');
        DB::statement('alter table users drop constraint if exists users_role_check');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['disabled_at', 'last_login_at']);
        });
    }
};
