<?php

namespace Tests\Feature\Tenancy;

use App\Models\Formula;
use Database\Seeders\ComplianceDemoSeeder;
use Database\Seeders\FormulationDemoSeeder;
use Database\Seeders\SyncConflictDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * U-04: the demo seeders the end-to-end run starts from resolve the Default tenant through the container (EnsureDefaultTenantAction needs CurrentTenant), run with nobody
 * signed in and leave their rows in the Default tenant.
 */
class DemoSeedersTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    public function test_the_sync_conflict_demo_seeder_runs_with_nobody_signed_in_and_seeds_the_default_tenant(): void
    {
        $this->seed(FormulationDemoSeeder::class);
        $this->seed(ComplianceDemoSeeder::class);
        $this->seed(SyncConflictDemoSeeder::class);

        $formula = Formula::query()->where('code', 'SYNC-DEMO-DUP')->firstOrFail();
        $this->assertNotNull($formula->tenant_id);
    }

    public function test_the_sync_conflict_demo_seeder_is_idempotent(): void
    {
        $this->seed(FormulationDemoSeeder::class);
        $this->seed(SyncConflictDemoSeeder::class);
        $this->seed(SyncConflictDemoSeeder::class);

        $this->assertSame(1, Formula::query()->where('code', 'SYNC-DEMO-DUP')->count());
    }
}
