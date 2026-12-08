<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| U-04: an account belongs to one tenant (the shared-database pattern), and the signed-in account's tenant is the tenant every scoped query uses
| (App\Support\Tenancy\CurrentTenant). Every existing account joins the Default tenant (created here when the install has none yet), so nothing changes
| for a single-tenant install. The tenant_id of the other tables already existed; only the accounts lacked it.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants');
        });

        $name = (string) config('formula.default_tenant_name');
        $tenantId = DB::table('tenants')->where('name', $name)->value('id');
        if ($tenantId === null && DB::table('users')->exists()) {
            $tenantId = (string) Str::uuid();
            DB::table('tenants')->insert(['id' => $tenantId, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($tenantId !== null) {
            DB::table('users')->whereNull('tenant_id')->update(['tenant_id' => $tenantId]);
        }

        // An account cannot exist without a tenant from here on (the factory, CreateUserAction and the owner command all set it).
        DB::statement('alter table users alter column tenant_id set not null');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
        });
    }
};
