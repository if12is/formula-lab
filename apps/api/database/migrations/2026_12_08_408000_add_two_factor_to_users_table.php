<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| U-08: optional TOTP second factor (RFC 6238). Off for every account until the account owner turns it on from their own settings screen.
| `two_factor_secret` holds the shared secret encrypted (the model casts it); it is pending until `two_factor_confirmed_at` is set by a correct code.
| `two_factor_recovery_codes` holds only hashes of the one-time recovery codes. `two_factor_last_step` is the time step of the last accepted code,
| so a code cannot be replayed. The account trail (user_access_events) gets the new event names; it stays append-only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->timestampTz('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->bigInteger('two_factor_last_step')->nullable();
        });

        DB::statement('alter table user_access_events drop constraint user_access_events_event_check');
        DB::statement("alter table user_access_events add constraint user_access_events_event_check check (event in ('created','signed_in','role_changed','disabled','enabled','password_changed','two_factor_enabled','two_factor_disabled','two_factor_failed','recovery_code_used','recovery_codes_regenerated','session_revoked','other_sessions_revoked'))");
    }

    public function down(): void
    {
        DB::statement('alter table user_access_events drop constraint user_access_events_event_check');
        DB::statement("alter table user_access_events add constraint user_access_events_event_check check (event in ('created','signed_in','role_changed','disabled','enabled','password_changed'))");

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_last_step']);
        });
    }
};
